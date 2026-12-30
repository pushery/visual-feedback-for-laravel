<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Channels\Mail;

use Illuminate\Container\Container;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Pushery\VisualFeedback\Attachments\AttachmentPolicy;
use Pushery\VisualFeedback\Data\Report;
use Pushery\VisualFeedback\Support\CategoryLabels;
use Pushery\VisualFeedback\Support\HeaderSafeEmail;

/**
 * The admin report mail — hard-won lessons encoded as behavior, not lore:
 *
 *  - The mailable is built inside the worker (`SendReportMail`), so a recipient set on the
 *    request with `Mail::to()` could never reach it: the recipient lives in the envelope, which
 *    reads it from the config the job carries.
 *  - The envelope is built strictly from config — no in-code fallback address (the drift
 *    being a hardcoded noreply@ that silently shadows the configured one).
 *  - The subject is CRLF-stripped, so a report subject can never inject a mail header.
 *  - Reply-To is the reporter (when `reply_to_reporter`), so a reply reaches the person, and
 *    only for an address that can head a mail: one of at most 254 characters, without a control
 *    character, that passes the strict RFC reading the guest form applies. Any other address
 *    leaves the mail without Reply-To and stays in the body.
 *  - The category label is resolved from `CategoryLabels` inside envelope()/content(), which
 *    Laravel runs under the mail's render locale (->locale()) — so it is localized in `mail.locale`,
 *    never in whatever locale the worker happens to carry.
 *
 * This is a plain mailable — the queuing is owned by the channel's SendReportMail job, which sends it synchronously inside the worker and then settles the delivery.
 * User content (message, subject, context values, metadata values) renders inert: fenced code
 * for the free text, MailCell-escaped cells for the table/list — no user Markdown/HTML/auto-links.
 */
final class ReportMail extends Mailable
{
    // The mail theme the application configures, plus the rule that wraps the fenced subject and
    // message on a narrow screen (resources/views/mail/theme.blade.php).
    public $theme = 'visual-feedback::mail.theme';

    /**
     * @param  array{to: ?string, from: array{address: ?string, name: ?string}, reply_to_reporter: bool, attach_files?: bool, disk?: ?string, subject_excerpt_length?: int, mailer?: ?string, subject_pattern?: ?string}  $mail
     */
    public function __construct(
        public readonly Report $report,
        public readonly array $mail,
        private readonly CategoryLabels $labels,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) $this->mail['from']['address'], $this->mail['from']['name']),
            to: [new Address((string) $this->mail['to'])],
            replyTo: $this->reporterReplyTo(),
            subject: $this->subjectLine(),
        );
    }

    /**
     * The reporter as the Reply-To address, or none.
     *
     * Neither check asks Symfony Mime, because its answer depends on its release: earlier ones
     * write a control character into the header as given, so a CR LF inside a quoted local part
     * becomes a header line of its own, and later ones refuse the address and the whole mail
     * with it. HeaderSafeEmail refuses comments, quoted local parts and folding whitespace, the
     * forms behind both, and it is the rule a guest's address already passed, so a signed-in
     * reporter's address from the user model is held to the same one.
     *
     * The length is checked first and ends the check, at the 254 characters SMTP carries, because
     * before Laravel 12.72 and 13.43 the `email` rule would read a longer address whole.
     *
     * @return list<Address>
     */
    private function reporterReplyTo(): array
    {
        // Where a signed-in reporter named another address in the form, the reply goes there. Read
        // with `??`, so a report a job carried from before the property existed answers as before.
        $email = $this->mail['reply_to_reporter'] ? ($this->report->reporter->replyEmail ?? $this->report->reporter->email) : null;

        if (! is_string($email) || $email === '' || preg_match('/[\x00-\x1F\x7F]/', $email) === 1) {
            return [];
        }

        if (Validator::make(['email' => $email], ['email' => ['bail', 'max:254', ...HeaderSafeEmail::RULES]])->fails()) {
            return [];
        }

        return [new Address($email)];
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'visual-feedback::mail.report',
            with: [
                'report' => $this->report,
                'categoryLabel' => $this->categoryLabel(),
                'submittedLabel' => $this->submittedLabel(),
                'modeLabel' => $this->modeLabel(),
            ],
        );
    }

    /**
     * The report's stored files as mail attachments — only in the `attach_files` mode (default).
     * A host with large reports sets `mail.attach_files` false to keep the mail small: the body
     * still lists how many files there are, but nothing is attached. Each file is pulled from the
     * configured (private) disk and named by its sanitized basename via ->as().
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if (($this->mail['attach_files'] ?? true) !== true) {
            return [];
        }

        // A job queued by an earlier release can carry no disk; it gets the same fallback as
        // every other reader rather than the application's default disk.
        $disk = is_string($this->mail['disk'] ?? null) && $this->mail['disk'] !== ''
            ? $this->mail['disk']
            : Container::getInstance()->make(AttachmentPolicy::class)->disk();

        return array_map(
            static fn (string $path): Attachment => Attachment::fromStorageDisk($disk, $path)->as(basename($path)),
            $this->report->attachments,
        );
    }

    /** The category label, resolved under the mail's render locale (see the class docblock). */
    private function categoryLabel(): string
    {
        return $this->labels->label($this->report->category);
    }

    /**
     * When the report arrived, as its reader writes a date and a time: in the language of the mail and the
     * application's time zone, with the zone named, because a mail is read where its sender is not.
     */
    private function submittedLabel(): string
    {
        $zone = config('app.timezone');

        return Date::instance($this->report->submittedAt)
            ->setTimezone(is_string($zone) && $zone !== '' ? $zone : 'UTC')
            ->settings(['locale' => app()->getLocale()])
            ->isoFormat('lll z');
    }

    /** The words for the widget mode, as the report browser names it; a mode without a translation reads as its own words. */
    private function modeLabel(): string
    {
        $key = 'visual-feedback::browser.modes.'.$this->report->mode;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($this->report->mode);
    }

    /** The subject line — CRLF-stripped so a report subject can never inject a mail header. */
    private function subjectLine(): string
    {
        $given = $this->oneLine($this->report->subject ?? '');
        $pattern = $this->mail['subject_pattern'] ?? null;

        if (is_string($pattern) && $pattern !== '') {
            return $this->patternedSubject($pattern, $given);
        }

        return $given !== '' ? $given : $this->composedSubject();
    }

    /**
     * The subject a widget instance asked for under `mail.instances`, its placeholders filled in.
     *
     * `{category}` is the category's label, `{subject}` the reporter's subject or, where there is
     * none, the first words of the message, and `{name}` the reporter's name or nothing. Every
     * value goes through the same one-line rule as the subject, and so does the result, so neither
     * the reporter nor the pattern can open a second header. A host that puts `{name}` into the
     * subject puts it where notifications and lock screens show it, which is its decision to make.
     */
    private function patternedSubject(string $pattern, string $given): string
    {
        return $this->oneLine(strtr($pattern, [
            '{category}' => $this->categoryLabel(),
            '{subject}' => $given !== '' ? $given : $this->messageExcerpt(),
            '{name}' => $this->oneLine($this->report->reporter->name ?? ''),
        ]));
    }

    /**
     * What a report with no subject of its own gets: `Category - the first words of the message`.
     *
     * The subject field is optional by design, so this is the ordinary case rather than an edge
     * one. The bare category label would make an inbox of twenty reports read as
     * "Bug / Bug / Feature / Bug" -- every line identical, none of them saying which to open.
     *
     * The excerpt comes from the message and from nothing else. Context and metadata are
     * host-supplied and can carry anything the host decided to attach, up to and including PII;
     * a subject line is the one part of a mail that shows up in notifications and lock screens.
     */
    private function composedSubject(): string
    {
        $excerpt = $this->messageExcerpt();

        return $excerpt === '' ? $this->categoryLabel() : $this->categoryLabel().' - '.$excerpt;
    }

    /**
     * The first words of the message, within the configured budget.
     *
     * Multibyte-safe by construction: `mb_substr` cuts on characters, and a byte-wise cut would
     * split a UTF-8 sequence and put a replacement glyph in the subject line. Where a word
     * boundary sits in the last 40% of the budget the cut moves back to it -- a break mid-word
     * reads like a defect rather than like an excerpt.
     *
     * The ellipsis is appended only when something was actually dropped. On a message that fits,
     * it would claim there is more to read.
     */
    private function messageExcerpt(): string
    {
        $budget = (int) ($this->mail['subject_excerpt_length'] ?? 60);

        if ($budget < 1) {
            return '';
        }

        $message = $this->oneLine($this->report->message);

        if ($message === '' || mb_strlen($message) <= $budget) {
            return $message;
        }

        $cut = mb_substr($message, 0, $budget);
        $space = mb_strrpos($cut, ' ');

        if ($space !== false && $space >= (int) ($budget * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut).'…';
    }

    /**
     * One line, one space between words -- and this is a security control, not tidiness.
     *
     * A mail header ends at a line break, so a value carrying `\r\n` can append headers of its
     * own. Both halves of the subject line come from the same untrusted place: free text typed by
     * an anonymous reporter, so the excerpt must not re-open the hole the subject already closed.
     *
     * The `[\r\n]` pass is redundant and stays on purpose. `\s+` already covers both characters,
     * so removing it changes nothing today -- and that is exactly why it is written out: the
     * whitespace collapse is cosmetic in intent and the sort of line somebody narrows to `[ \t]+`
     * while tidying up, at which point the security property leaves with it and nothing that
     * checks the spacing notices. A named barrier survives a tidy-up; an implied one does not.
     *
     * Collapsing the rest is the ordinary half: a message that opens with three blank lines must
     * not produce an excerpt that is all spaces.
     */
    private function oneLine(string $value): string
    {
        $withoutBreaks = (string) preg_replace('/[\r\n]+/', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $withoutBreaks));
    }
}
