<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Livewire;

use DateTimeImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Psr\Log\LoggerInterface;
use Pushery\VisualFeedback\Abuse\BuiltinAbuseGate;
use Pushery\VisualFeedback\Abuse\FormOpenedAt;
use Pushery\VisualFeedback\Abuse\ReportAttempt;
use Pushery\VisualFeedback\Attachments\AttachmentPolicy;
use Pushery\VisualFeedback\Attachments\EmptyDirectoryPruner;
use Pushery\VisualFeedback\Attachments\FilenameSanitizer;
use Pushery\VisualFeedback\Context\ContextRegistry;
use Pushery\VisualFeedback\Contracts\ResolvesReporter;
use Pushery\VisualFeedback\Data\ReportContextEntry;
use Pushery\VisualFeedback\Events\RejectionReason;
use Pushery\VisualFeedback\Events\ReportRejected;
use Pushery\VisualFeedback\Livewire\Concerns\RestoresNulledProperties;
use Pushery\VisualFeedback\Metadata\MetadataSanitizer;
use Pushery\VisualFeedback\Privacy\PrivacyNotice;
use Pushery\VisualFeedback\Submission\SubmissionInput;
use Pushery\VisualFeedback\Submission\SubmissionResult;
use Pushery\VisualFeedback\Submission\SubmitReport;
use Pushery\VisualFeedback\Submission\ValidationFailure;
use Pushery\VisualFeedback\Support\CategoryLabels;
use Pushery\VisualFeedback\Support\ClientConfig;
use Pushery\VisualFeedback\Support\FieldLabel;
use Pushery\VisualFeedback\Support\Settings;
use Pushery\VisualFeedback\Support\WidgetAvailability;
use Pushery\VisualFeedback\Support\WidgetInstance;
use Pushery\VisualFeedback\Support\WidgetTexts;
use Throwable;

/**
 * The feedback widget — a thin shell over the transport-agnostic SubmitReport pipeline.
 * It binds the form, hands the pipeline a plain SubmissionInput, and reflects the
 * result. `mode` (modal | inline) is a per-instance override, clamped on every request
 * rather than locked -- see the property. The reset lifecycle lets a reporter file a second report
 * in the same session; without a reset, a screenshot button that has been used once stays gone.
 *
 * Not an extension point. The class is not final because the package's own browser tests extend
 * it to seed state a real upload would produce, and nothing in it is held stable for a subclass
 * across releases. Publish the views to change what the widget shows, and use the channels and
 * events to act on a report.
 */
class ReportWidget extends Component
{
    use RestoresNulledProperties;
    use WithFileUploads {
        _startUpload as private startLivewireUpload;
        _finishUpload as private finishLivewireUpload;
    }

    /**
     * The shapes this widget renders, and the only values `$mode` may hold.
     *
     * Named here because two places decide it -- the mount prop and the per-request clamp --
     * and a set written twice is a set that disagrees with itself the first time a third shape
     * arrives.
     *
     * @var list<string>
     */
    public const array MODES = ['modal', 'inline'];

    /**
     * Which shape this instance renders: `modal` or `inline`.
     *
     * Deliberately not #[Locked], for the reason the form's open time is held on the server
     * (FormOpenedAt). A lock throws when a request writes the property, before any method of this
     * component runs, so nothing here can catch it, and outside debug mode Livewire answers with a
     * bare 419. This widget hangs in the host's layout, and visitors met that 419 on pages that
     * were only being navigated with `wire:navigate`.
     *
     * The guarantee a lock would give is kept, and kept where it can be checked: the
     * value is normalized on every request, so it is one of {@see modes} whatever arrives. Every
     * reader -- the rendered shape, the screenshot default, the FAB condition, and the `mode` this
     * records on a submitted report -- therefore sees a value this package chose from its own set.
     *
     * What a client can do is render their own widget in the other shape and have the report
     * say so. That is their own page and their own record of it; a 419 for everybody navigating
     * past is the worse trade by a distance. The per-instance override stays, which is why the
     * snapshot value is normalized rather than re-derived: a host placing two widgets on one page
     * mixes the shapes deliberately, and re-deriving would collapse both onto the configured one.
     */
    public string $mode = 'modal';

    /**
     * Per-instance category override. Empty falls back to the configured categories.
     * Sealed with the other mount props (see $sealedProps), so the client cannot widen or swap
     * the offered categories after mount.
     *
     * @var list<string>
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request, because a widened list does not merely change the select -- it widens `allowedCategories` at the validation seam.
    public array $availableCategories = [];

    /**
     * Per-instance context entries, supplied only as mount props by host code. Sealed with
     * the other mount props (see $sealedProps), so there is no client-callable path to set or
     * widen the report's context — the structural fix for that authorization defect. Each entry is a plain array
     * (key/label/value[/url/identifier]); the host authorizes what it puts here.
     *
     * @var list<array<string, mixed>>
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request. Its content reaches the report, so the guarantee has to survive the round trip rather than be asserted once.
    public array $context = [];

    /**
     * Per-instance field overrides (e.g. ['subject' => false]), sealed with the other mount
     * props (see $sealedProps). A key present here wins over config('visual-feedback.fields.*');
     * absent falls back to config.
     *
     * @var array<string, mixed>
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request, because a changed mode here decides which fields are required.
    public array $fields = [];

    /**
     * Per-instance mail recipient. Where this widget's reports go, overriding
     * `mail.to`: a docs page and a billing page in the same app can reach different teams.
     * Validated as an address in mount(), so an invalid one fails loudly at the call site
     * instead of silently swallowing every report from that page.
     *
     * Deliberately not #[Locked], for the reason `mode` is not: a lock throws when a request writes
     * the property, before any method here runs, and on a widget in the host's layout the 419 it
     * answers with reached ordinary `wire:navigate` traffic, where the application cannot catch it.
     *
     * The guarantee is kept, where it can be checked. This value decides where the mail goes,
     * so it is
     * checked against {@see aPermittedRecipient()} on the way in and on every request after:
     * `mail.to` or an address the host listed under `mail.allowed_recipients`, and otherwise
     * `null`, which is `mail.to`. A browser can therefore write whatever it likes into the
     * snapshot and still not move one report.
     */
    public ?string $recipient = null;

    /**
     * Per-instance capture switch, sealed with the other mount props (see $sealedProps).
     * `null` follows the config default (which is
     * itself modal-only, see screenshotEnabled()); `false` removes the capture UI from this
     * widget even where the config allows it — a page showing someone else's data has good
     * reason to refuse screenshots regardless of the app-wide setting.
     *
     * Named `withScreenshot`, not `screenshot`: that name is already the uploaded capture
     * below, and one property cannot be both the switch and the file.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request. A host that refused the capture on one page keeps refusing it, and the tag may still widen it on an inline widget.
    public ?bool $withScreenshot = null;

    /**
     * The host's own sentence above the fields, such as who reads a report and who gets a copy.
     *
     * Rendered as text, never as markup, and named by the dialog's `aria-describedby`, so a screen
     * reader reads it when the panel opens. Sealed with the other mount props, so what the reporter
     * reads is what the host wrote. Null renders nothing.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request, as above.
    public ?string $notice = null;

    /**
     * The name this widget answers to, for a page with more than one modal widget: an open event
     * that names it opens it, and one that names no widget opens a widget without a name
     * ({@see WidgetInstance}). Sealed with the other mount props: the name decides the sender and
     * subject under `mail.instances`, the event under `matomo.instances` and the pot `rateLimit`
     * counts in, so it has to be the tag's. A client that rewrote it could otherwise leave a
     * stricter pot for a fresh one on every request.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request.
    public ?string $instance = null;

    /**
     * This widget's own words for its heading, button, confirmation, failure line, category label,
     * rate limit and failed challenge ({@see WidgetTexts}). Sealed with the other mount props, so
     * what the reporter reads is what the host wrote. Empty takes the catalog's lines.
     *
     * @var array<string, string>
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request.
    public array $texts = [];

    /**
     * The longest message this widget accepts, at most `fields.message.max_length`: a widget can
     * ask for less than the configuration, never for more. Null takes the configured length.
     * Sealed, because the server validates against it.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request.
    public ?int $messageMaxLength = null;

    /**
     * Reports an hour one reporter may send through the widgets of this instance name, counted on
     * top of `abuse.rate_limit`, `abuse.guest_rate_limit` and `abuse.global_rate_limit`, never
     * instead of them. Sealed, because the abuse floor counts against it. Null sets no pot.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request.
    public ?int $rateLimit = null;

    /**
     * Whether the report keeps the query of the page it was filed from, for a page whose filters
     * are its query. Null leaves it to `metadata.url_query`. Sealed, because the query can carry a
     * signed URL or an address, and whether it is kept is the host's call for each page.
     */
    // Client-writable in the snapshot and restored from the sealed copy on every request.
    public ?bool $urlQuery = null;

    /**
     * The mount props as this widget received them, sealed so the round trip cannot change them.
     *
     * This is what `#[Locked]` should have been. A lock forbids a write and throws while doing it,
     * before any method of the component runs, where nothing can catch it, and on a widget living
     * in the host's layout the 419 it answers with reached ordinary `wire:navigate` traffic.
     *
     * The question a lock was actually standing in for is about origin: did this value come from
     * the Blade tag, or from the browser? `mount()` runs once and the tag is never evaluated again,
     * so nothing in Livewire can answer it — unless the answer travels along. It does here, and
     * encrypted rather than signed, so a client can neither forge it nor read the values out of the
     * page. On every request the five properties are restored from it.
     *
     * Note: a copy, not a digest, and the difference is the whole design. A digest detects tampering
     * and cannot undo it: the tag values would be gone, the fallback would have to be the
     * configuration, and a client could then tamper on purpose to pull a page onto the wider
     * defaults. That is the same widening through the back door. A copy carries the values, so
     * there is something to restore to.
     *
     * Failing to open it -- or opening to another widget's copy -- leaves nothing trustworthy, and
     * the widget then stops accepting reports until the page is reloaded (see restoreMountProps()).
     * A fallback to the configuration there would be the back door this copy exists to close. It
     * still does not throw.
     *
     * Two paths carry a changed value in, and both restore from this copy. Livewire's protocol
     * sends property changes as update entries, which the `updatedX()` hooks see; a value changed
     * in the snapshot's own data block and sent with no update entry reaches only `hydrate()`.
     * The second path is rare and real, so the hydrate call stays.
     */
    public string $sealedProps = '';

    public string $category = '';

    public ?string $subject = null;

    public string $message = '';

    public ?string $guestName = null;

    public ?string $guestEmail = null;

    public ?string $guestPhone = null;

    /**
     * Raw browser metadata collected client-side (url, viewport, language, …). Untrusted
     * — the MetadataSanitizer enforces the allowlist, the length caps, and the never-IP
     * rule on submit, so a client can only ever inject allowlisted, capped values.
     *
     * @var array<string, mixed>
     */
    public array $metadata = [];

    /**
     * Honeypot — a hidden field a bot fills and a human never sees. Its name is deliberately
     * non-semantic: a field named `website`/`email` is filled by browser autofill / password
     * managers even with autocomplete="off", so a real user with autofill would trip the trap
     * and their report would be silently dropped — a hidden field is not invisible to a password manager. A
     * non-empty value is a silent decoy rejection (success UI, nothing stored).
     */
    public string $feedbackReference = '';

    /**
     * Reporter file uploads. WithFileUploads holds these as TemporaryUploadedFile at the
     * UI boundary; submit() stores them and passes only paths onward (the arch guard keeps
     * the upload type from leaking past this component). Validated in real time against the
     * perimeter rules on every upload, and again server-side by the AttachmentValidator.
     *
     * @var array<int, mixed>
     */
    public array $attachments = [];

    /**
     * One reporter upload at a time, for an application whose temporary upload disk is on S3.
     * Livewire refuses a file input with `multiple` there before a byte moves, with its
     * `S3DoesntSupportMultipleFileUploads`, so the form then binds its input here, without
     * `multiple`, and each file the reporter picks joins $attachments on its own. On every
     * other disk the input binds $attachments and takes several files in one pick.
     */
    public ?TemporaryUploadedFile $attachmentUpload = null;

    /**
     * The client-captured screenshot, uploaded via the capture module's swappable
     * uploader ($wire.upload). Held as a TemporaryUploadedFile at the UI boundary,
     * stored to a path on submit; the ScreenshotValidator re-checks it server-side.
     */
    public ?TemporaryUploadedFile $screenshot = null;

    /**
     * The capture stage that produced the screenshot — `native` (pixel-exact getDisplayMedia)
     * or `dom` (the DOM-renderer reconstruction). Client-set via the capture module's onStage
     * seam, so it is untrusted: it is validated to the known set and recorded on the report
     * only when a screenshot was actually attached (see submit()). It tells the recipient which
     * stage the browser says it used. The server cannot check that against the file, so the
     * report mail marks the value as reported by the browser.
     */
    public ?string $screenshotStage = null;

    /**
     * Whether a capture is sitting in the preview with Attach / Discard / Retake under it.
     *
     * A screenshot exists only in the reporter's browser until `attach()` uploads it, so pressing
     * Send from the preview used to submit the report without it — no hint, no error, and a
     * success message afterwards. Somebody takes a screenshot because words were not enough, and
     * that was the part that disappeared.
     *
     * Client-set through the capture module's `onPending` seam and therefore untrusted, which
     * costs nothing here: the only thing a forged value can do is refuse the forger's own submit.
     * Auto-attaching instead would have been the smaller change and the wrong one — Discard
     * exists because a screenshot is sometimes deliberately not sent, and attaching for them
     * overrides exactly that intent.
     */
    public bool $screenshotPending = false;

    /**
     * Whether the screenshot was edited in the browser before it was attached: cropped, or drawn on.
     *
     * A cropped picture no longer matches the viewport the report's metadata describes, and the
     * recipient has to know that. Client-set through the capture module's `onEdited` seam, so it is
     * the browser's word, as the capture stage is, and recorded only when a screenshot was attached
     * and only as a real `true` (see submit()).
     *
     * Typed `mixed` on purpose. Livewire assigns a client value without strict types, so a `bool`
     * would read the string `"yes"` as true and answer an array with a 419, and neither is what the
     * capture module sends. Here any other value is kept and ignored.
     *
     * @var mixed the browser's word, of any type, of which only a real true counts
     */
    public mixed $screenshotEdited = false;

    public bool $privacyAcknowledged = false;

    /**
     * Whether a modal's form is part of the render.
     *
     * A modal renders its form only once it was opened. The widget sits in the host's layout and so in every
     * response, the form is most of its weight, and few visitors open the dialog, so the first response of a
     * page carries the dialog's heading and leaves the rest out. markOpened() sets this, and from that round
     * trip on every render carries the form. An inline widget shows its form at once and never reads it.
     *
     * A client may set it like any other property of the display, and nothing but the render depends on it: a
     * client that sets it gets the form it would get by opening the dialog.
     */
    public bool $formRendered = false;

    public bool $submitted = false;

    public bool $failed = false;

    /**
     * How many submits have failed on this widget. The view moves focus to the offending
     * field when a submit fails, and an Alpine effect only re-runs when a value changes —
     * `failed` goes false→true inside a single round-trip, so the client only ever observes
     * true→true and a second consecutive failure would move no focus at all. A counter
     * changes on every failure, so the focus move survives repetition.
     */
    public int $failureCount = 0;

    /**
     * Which field the last failure belongs to — `privacy` when the guest privacy
     * acknowledgment is missing, otherwise `message`. Without it every failure focused the
     * message field, including the one caused by an unticked privacy checkbox further down
     * the form: the reporter was dropped on a control that had nothing to do with the error.
     */
    public ?string $failedField = null;

    /** The reason in the reporter's words, when the pipeline named one; null falls back to the generic line. */
    public ?string $failedMessage = null;

    /**
     * Whether the field named above is genuinely invalid — as opposed to merely being where the
     * reporter's attention should go.
     *
     * These are two different questions and the obvious shortcut gets them wrong.
     * `$failedField` is a focus target: three paths set it to `message` while the message the
     * reporter wrote is perfectly fine — a listener veto, a rate limit, and the master switch
     * being off (which fabricates a failure on `message` so the operator's line has somewhere to
     * land). Marking that control `aria-invalid` would tell a screen reader the text is wrong
     * because the widget is switched off.
     *
     * So the discrimination happens where the reason is still known: only
     * `RejectionReason::Validation` — and the privacy acknowledgment, which is a field error the
     * reporter can fix on the spot — set this. Everything else leaves it false and the message
     * stays in the shared alert region, unattributed, which is the honest place for it.
     */
    public bool $failedFieldInvalid = false;

    /**
     * Client-supplied challenge data, bound by whatever markup `abuse.challenge_view` renders.
     *
     * Deliberately not #[Locked]: the whole point is that the browser writes into it. That makes
     * every value here attacker-controlled, which is exactly what a challenge token is — the gate
     * verifying it treats it as a claim to check, never as a fact.
     *
     * Nothing else in this package reads it, so a hostile value cannot reach anything of the package's: it
     * is never stored, queued, mailed, logged or rendered. What it can do is make a gate throw,
     * and what that costs is the host's choice: an additional gate that throws fails open by
     * default, leaving the always-on floor plus an error in the log, and under
     * `abuse.drivers.<name>.on_error = 'closed'` it refuses instead. Both are bad outcomes to
     * reach by sending a malformed field — a gate that verifies a token should therefore treat a
     * surprising shape as a failed challenge rather than let it become an exception.
     *
     * Typed `mixed`, not `scalar|null`: Livewire hydrates whatever the client sends and nothing
     * coerces it, so the narrower annotation would be a promise the runtime does not keep — and
     * PHPStan honors annotations, so a gate author would be handed a guarantee a request can
     * break. `$metadata` above carries the wide type for the same reason.
     *
     * @var array<string, mixed>
     */
    public array $challenge = [];

    /**
     * The properties whose value must come from the tag rather than from the browser.
     *
     * Named once because three methods walk it, and a list written three times is a list that
     * disagrees with itself the first time another prop arrives.
     *
     * @var list<string>
     */
    private const array SEALED = ['availableCategories', 'context', 'fields', 'withScreenshot', 'notice', 'instance', 'texts', 'messageMaxLength', 'rateLimit', 'urlQuery'];

    /**
     * What the sealed properties hold while the seal will not open: none of the tag's own
     * categories, context or field modes, so the configuration's are rendered, no capture, no
     * notice, no name, the catalog's texts and the configured limits.
     *
     * One list for both readers. restoreMountProps() renders from it, and restoreAfterAWrite()
     * compares a write with it, so a page with a broken seal that sends back what it was rendered
     * with stays quiet, and any other value is reported as it would be against an intact seal.
     */
    private const array UNSEALED = [
        'availableCategories' => [], 'context' => [], 'fields' => [], 'withScreenshot' => false, 'notice' => null,
        'instance' => null, 'texts' => [], 'messageMaxLength' => null, 'rateLimit' => null, 'urlQuery' => null,
    ];

    /** The request attribute that lists the sealed properties this request has reported a write to. */
    private const string SEALED_WRITES_REPORTED = 'visual-feedback.sealed-writes-reported';

    /** Put the mount props beyond the round trip. Called once, at the end of mount(). */
    private function sealMountProps(): void
    {
        $values = [];

        foreach (self::SEALED as $property) {
            $values[$property] = $this->{$property};
        }

        // Bound to this component, and that is not decoration: without the id, a seal is portable
        // between widgets of the same application. A page offering one category could be handed
        // the seal of a page offering two and accept the wider list -- which reaches
        // `allowedCategories` at the validation seam, so the replay would widen what the server
        // accepts. The values are the host's own either way, which is exactly why it looks
        // harmless and is not.
        $values['id'] = $this->getId();

        // Encrypted, not merely signed: a signature would keep the values readable in the page,
        // which is the other half of what the lock never gave. Laravel's own key, and its encrypter
        // opens what an older key sealed while that key stays in APP_PREVIOUS_KEYS. A page sealed
        // under a key no longer listed reads as a tamper: it asks the reporter to reload before
        // sending, and nothing throws.
        $this->sealedProps = Crypt::encryptString((string) json_encode($values));
    }

    /**
     * Restore the sealed properties from the copy, or stop accepting if it will not open.
     *
     * A copy that will not open leaves nothing trustworthy to restore to. Keeping the arriving
     * values would make a forged seal the way to keep a forged prop, and falling back to the
     * configuration would let a client break the seal on purpose to pull the page onto the wider
     * defaults: every category instead of this widget's few, the configured field modes instead of
     * the page's, and the capture back on where the host had refused it.
     *
     * So the props go to the configuration only for rendering, the capture is switched off, and
     * the broken seal is left as it is rather than sealed again over those values. Every later
     * request finds it broken too, and submit() refuses until the page is reloaded.
     */
    private function restoreMountProps(): void
    {
        $values = $this->openTheSeal() ?? self::UNSEALED;

        $this->availableCategories = $values['availableCategories'];
        $this->context = $values['context'];
        $this->fields = $values['fields'];
        $this->withScreenshot = $values['withScreenshot'];
        $this->notice = $values['notice'];
        $this->instance = $values['instance'];
        $this->texts = $values['texts'];
        $this->messageMaxLength = $values['messageMaxLength'];
        $this->rateLimit = $values['rateLimit'];
        $this->urlQuery = $values['urlQuery'];
    }

    /**
     * The sealed copy as this widget's own values, or null if it is not that.
     *
     * Three ways to be null, and they are one answer on purpose: the copy will not decrypt, it
     * belongs to another widget, or it does not hold the shape this widget sealed. All three mean
     * "nothing trustworthy is left", and the caller answers all three from the configuration.
     *
     * The shape is checked rather than repaired. `mount()` filters the rows before it seals them, so
     * a malformed row cannot come from this widget, and skipping one would keep the rest of a copy
     * this widget did not seal. Rejecting the whole copy says the stronger thing -- a copy that is
     * not what this widget sealed is not partially used.
     *
     * A copy sealed before `instance`, `texts`, `messageMaxLength`, `rateLimit` and `urlQuery` were
     * sealed has none of them, and reads as a widget mounted without them: open pages keep working across
     * the update rather than being refused until a reload. Present, each one has to have the shape
     * mount() gave it.
     *
     * @return array{availableCategories: list<string>, context: list<array<string, mixed>>, fields: array<string, mixed>, withScreenshot: ?bool, notice: ?string, instance: ?string, texts: array<string, string>, messageMaxLength: ?int, rateLimit: ?int, urlQuery: ?bool}|null
     */
    private function openTheSeal(): ?array
    {
        try {
            $values = json_decode(Crypt::decryptString($this->sealedProps), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($values) || ($values['id'] ?? null) !== $this->getId()) {
            return null;
        }

        $categories = $values['availableCategories'] ?? null;
        $context = $values['context'] ?? null;
        $fields = $values['fields'] ?? null;
        $withScreenshot = $values['withScreenshot'] ?? null;
        $notice = $values['notice'] ?? null;

        if (! is_array($categories) || ! is_array($context) || ! is_array($fields)) {
            return null;
        }

        if (($withScreenshot !== null && ! is_bool($withScreenshot)) || ($notice !== null && ! is_string($notice))) {
            return null;
        }

        $instance = $values['instance'] ?? null;
        $texts = $values['texts'] ?? [];
        $messageMaxLength = $values['messageMaxLength'] ?? null;
        $rateLimit = $values['rateLimit'] ?? null;
        $urlQuery = $values['urlQuery'] ?? null;

        if (($instance !== null && (! is_string($instance) || WidgetInstance::name($instance) !== $instance))
            || ! is_array($texts)
            || ($messageMaxLength !== null && (! is_int($messageMaxLength) || $messageMaxLength < 1))
            || ($rateLimit !== null && (! is_int($rateLimit) || $rateLimit < 1))
            || ($urlQuery !== null && ! is_bool($urlQuery))) {
            return null;
        }

        $ownTexts = [];

        foreach ($texts as $key => $text) {
            if (! is_string($key) || ! array_key_exists($key, WidgetTexts::KEYS) || ! is_string($text)) {
                return null;
            }

            $ownTexts[$key] = $text;
        }

        $strings = array_values(array_filter($categories, is_string(...)));
        $rows = array_values(array_filter($context, is_array(...)));

        // Counted rather than filtered-and-hoped: if anything was dropped, the copy did not hold
        // what this widget sealed, and a partially usable copy is the one outcome to refuse.
        if (count($strings) !== count($categories) || count($rows) !== count($context)) {
            return null;
        }

        $keyed = [];

        foreach ($fields as $field => $mode) {
            if (! is_string($field)) {
                return null;
            }

            $keyed[$field] = $mode;
        }

        $shaped = [];

        foreach ($rows as $row) {
            $entry = [];

            foreach ($row as $key => $value) {
                if (! is_string($key)) {
                    return null;
                }

                $entry[$key] = $value;
            }

            $shaped[] = $entry;
        }

        return [
            'availableCategories' => $strings,
            'context' => $shaped,
            'fields' => $keyed,
            'withScreenshot' => $withScreenshot,
            'notice' => $notice,
            // Narrowed again rather than trusted from the check above, so every reader meets the type.
            'instance' => is_string($instance) ? $instance : null,
            'texts' => $ownTexts,
            'messageMaxLength' => is_int($messageMaxLength) ? $messageMaxLength : null,
            'rateLimit' => is_int($rateLimit) ? $rateLimit : null,
            'urlQuery' => is_bool($urlQuery) ? $urlQuery : null,
        ];
    }

    /**
     * The recipient this widget is allowed to name, or null for the configured default.
     *
     * Permitted means `mail.to` or listed under `mail.allowed_recipients`. Everything else answers
     * null, which the mail channel reads as "use `mail.to`" — so an address that is not permitted
     * cannot redirect a report, it does not reach the header.
     *
     * The comparison is case-insensitive on the whole address, which is coarser than the RFC (the
     * local part is technically case-sensitive) and correct for what this list is: a host writing
     * down its own inboxes, not a mail server routing between two of them.
     */
    private function aPermittedRecipient(?string $address): ?string
    {
        if (! is_string($address) || $address === '') {
            return null;
        }

        $configured = config('visual-feedback.mail.to');
        $allowed = config('visual-feedback.mail.allowed_recipients');

        $permitted = array_map(
            static fn (string $one): string => mb_strtolower(trim($one)),
            array_filter(
                array_filter([$configured, ...(is_array($allowed) ? $allowed : [])], is_string(...)),
                static fn (string $one): bool => trim($one) !== '',
            ),
        );

        return in_array(mb_strtolower(trim($address)), $permitted, true) ? $address : null;
    }

    /**
     * Normalize whatever arrived into a shape this widget actually renders.
     *
     * One function for both entry points. The mount prop goes through it so a host writing
     * `mode="banana"` gets the configured default instead of a value every `@if` below compares
     * false against -- which would render a widget with no trigger and no form, reachable by
     * nobody. And the hydrated snapshot goes through it because that is where an arbitrary value
     * arrives from, with no lock on the property.
     *
     * `null` is not a failure: it is the documented way to say "take the default", and the default
     * is the host's `ui.trigger`.
     */
    private function aShapeThisWidgetRenders(?string $shape): string
    {
        if (is_string($shape) && in_array($shape, self::MODES, true)) {
            return $shape;
        }

        return config('visual-feedback.ui.trigger') === 'inline' ? 'inline' : 'modal';
    }

    /**
     * Livewire's hook on every request of this component, the one that mounts it and every update after it. With
     * `not_found_for_guests` on, a request without an account answers 404, as a page answers a guest it does not
     * serve, so a snapshot that outlived its session reaches nothing.
     */
    public function boot(): void
    {
        if (app(Settings::class)->notFoundForGuests() && app(ResolvesReporter::class)->resolve()->isGuest) {
            abort(404);
        }
    }

    /**
     * Livewire's per-request entry point, and the reason this component needs no lock.
     *
     * It runs after the snapshot is restored and before anything reads a property, so a client can
     * send whatever it likes and every reader still meets a value from {@see modes}. What a lock
     * would promise is checked where the value is used, instead of thrown about where nobody can
     * catch it.
     */
    public function hydrate(): void
    {
        $this->mode = $this->aShapeThisWidgetRenders($this->mode);
        $this->recipient = $this->aPermittedRecipient($this->recipient);
        $this->restoreMountProps();
    }

    /**
     * The first hook of every update, before the hook of the property: a property a client wrote
     * `null` into gets its default back (see {@see RestoresNulledProperties}), and `mode` the
     * configured shape, the documented meaning of `null` for it.
     */
    public function updated(string $property): void
    {
        if ($this->restoreANulledProperty($property) === 'mode') {
            $this->mode = $this->aShapeThisWidgetRenders(null);
        }
    }

    /**
     * The same restore for the value being written in this request, one hook per property.
     *
     * Livewire hydrates, then applies the client's updates, then runs methods -- so the hook above
     * cannot see a write that happens after it: with only the hydrate side, a value written into
     * `fields` in the same request is read back as written, and the validation built from it uses
     * it.
     */
    public function updatedAvailableCategories(): void
    {
        $this->restoreAfterAWrite('availableCategories');
    }

    public function updatedContext(): void
    {
        $this->restoreAfterAWrite('context');
    }

    public function updatedFields(): void
    {
        $this->restoreAfterAWrite('fields');
    }

    public function updatedWithScreenshot(): void
    {
        $this->restoreAfterAWrite('withScreenshot');
    }

    public function updatedNotice(): void
    {
        $this->restoreAfterAWrite('notice');
    }

    public function updatedInstance(): void
    {
        $this->restoreAfterAWrite('instance');
    }

    public function updatedTexts(): void
    {
        $this->restoreAfterAWrite('texts');
    }

    public function updatedMessageMaxLength(): void
    {
        $this->restoreAfterAWrite('messageMaxLength');
    }

    public function updatedRateLimit(): void
    {
        $this->restoreAfterAWrite('rateLimit');
    }

    public function updatedUrlQuery(): void
    {
        $this->restoreAfterAWrite('urlQuery');
    }

    /**
     * A forged seal is answered the same way a forged property is: from the copy, or the config.
     *
     * A page never writes the seal itself, so any write to it is an attempt and is reported as one.
     */
    public function updatedSealedProps(): void
    {
        $this->reportAWriteToASealedProp('sealedProps');
        $this->restoreMountProps();
    }

    /** The recipient half of the same pair -- see updatedMode() for why both hooks are needed. */
    public function updatedRecipient(): void
    {
        $arrived = $this->recipient;

        $this->recipient = $this->aPermittedRecipient($this->recipient);

        if (is_string($arrived) && $arrived !== '' && $this->recipient === null) {
            $this->reportAWriteToASealedProp('recipient');
        }
    }

    /**
     * Restore after a client wrote one of the sealed props, and say so when the write changed it.
     *
     * The restore is silent on purpose: it is what ended the 419s that ordinary navigation used to
     * raise. That also took away the only trace a real attempt left, so the difference is looked at
     * first. Navigation sends back the value the page was rendered with and stays quiet; a value
     * that differs from the sealed one never comes from the rendered page. With the seal broken,
     * the page was rendered from UNSEALED, so that is the value a write is compared with.
     */
    private function restoreAfterAWrite(string $property): void
    {
        $sealed = $this->openTheSeal() ?? self::UNSEALED;

        $written = match ($property) {
            'availableCategories' => $this->availableCategories,
            'context' => $this->context,
            'fields' => $this->fields,
            'notice' => $this->notice,
            'instance' => $this->instance,
            'texts' => $this->texts,
            'messageMaxLength' => $this->messageMaxLength,
            'rateLimit' => $this->rateLimit,
            'urlQuery' => $this->urlQuery,
            default => $this->withScreenshot,
        };

        if ($written !== $sealed[$property]) {
            $this->reportAWriteToASealedProp($property);
        }

        $this->restoreMountProps();
    }

    /**
     * A warning naming the property and never its value: what arrived is the attacker's text, and a
     * log is the wrong place to keep it.
     *
     * At most one line a minute per property, for the whole application. A request may carry two
     * hundred components with six sealed properties each and is free to repeat, and every write
     * in it would have been a line in the host's log. The first attempt of each minute is named,
     * which is what the line is for: knowing that somebody tries. The request remembers what it
     * has already reported, so a batch asks the cache once per property rather than once per
     * write. A cache that cannot answer lets the line through.
     */
    private function reportAWriteToASealedProp(string $property): void
    {
        $request = request();
        $reported = $request->attributes->get(self::SEALED_WRITES_REPORTED);
        $reported = is_array($reported) ? $reported : [];

        if (in_array($property, $reported, true)) {
            return;
        }

        $request->attributes->set(self::SEALED_WRITES_REPORTED, [...$reported, $property]);

        if (! rescue(static fn (): bool => Cache::add('visual-feedback:sealed-write-reported:'.$property, true, 60), true, false)) {
            return;
        }

        app(LoggerInterface::class)->warning(
            'visual-feedback: a request tried to change a widget property the page cannot change; the sealed value was kept',
            ['component' => $this->getName(), 'property' => $property],
        );
    }

    /**
     * The same clamp on the other half of the request, and it is not redundant.
     *
     * Livewire's order is hydrate, then apply the client's updates, then run methods. So
     * {@see hydrate()} normalizes the value that arrived and cannot see the one being written in
     * the same request -- a client setting `mode` would be read unnormalized by everything after
     * it, including the shape recorded on a report submitted in that very request: with only the
     * hydrate hook, a client writing `banana` reads `banana` back.
     *
     * Both hooks matter and neither covers the other: the first is what keeps the 419 away, the
     * second is what keeps the promise a lock would make.
     */
    public function updatedMode(): void
    {
        $this->mode = $this->aShapeThisWidgetRenders($this->mode);
    }

    /**
     * @param  list<string>  $categories  per-instance category override (empty = config default)
     * @param  list<array<string, mixed>>  $context  host-built instance context entries
     * @param  array<string, mixed>  $fields  per-instance field overrides (e.g. ['subject' => false])
     * @param  ?string  $recipient  per-instance mail recipient, overriding `mail.to`
     * @param  ?string  $mode  `modal` or `inline`; null takes the default from `ui.trigger`
     * @param  ?bool  $withScreenshot  per-instance capture switch (null = the modal-only default)
     * @param  ?string  $notice  the host's sentence above the fields; null or blank renders none
     * @param  array<mixed>  $texts  this widget's own words, keyed as {@see WidgetTexts::KEYS}
     * @param  ?int  $messageMaxLength  the longest message, at most `fields.message.max_length`
     * @param  ?int  $rateLimit  reports an hour per reporter through this instance name, on top of the global limits
     * @param  ?bool  $urlQuery  whether a report keeps the query of the page; null leaves it to `metadata.url_query`
     * @param  ?string  $instance  the name this widget answers to on a page with more than one; null for none
     */
    public function mount(?string $mode = null, array $categories = [], array $context = [], array $fields = [], ?string $recipient = null, ?bool $withScreenshot = null, ?string $notice = null, ?string $instance = null, array $texts = [], ?int $messageMaxLength = null, ?int $rateLimit = null, ?bool $urlQuery = null): void
    {
        $this->instance = WidgetInstance::name($instance);
        $this->texts = WidgetTexts::of($texts);

        foreach (['messageMaxLength' => $messageMaxLength, 'rateLimit' => $rateLimit] as $prop => $value) {
            if ($value !== null && $value < 1) {
                // A developer-supplied prop, like the recipient below: a length or a limit under one
                // means nothing a widget can do, so it fails where somebody can fix it.
                throw new InvalidArgumentException("visual-feedback: the {$prop} mount prop must be at least 1.");
            }
        }

        $this->messageMaxLength = $messageMaxLength;
        $this->rateLimit = $rateLimit;
        $this->urlQuery = $urlQuery;
        if ($recipient !== null && filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            // A developer-supplied prop: fail at the call site rather than silently mailing
            // reports into nowhere. FILTER_VALIDATE_EMAIL also rejects the newline that
            // would turn this into a mail-header injection.
            throw new InvalidArgumentException('visual-feedback: the recipient mount prop must be a valid email address.');
        }

        if ($recipient !== null && $this->aPermittedRecipient($recipient) === null) {
            // A developer-supplied prop again, and the second half of the same idea as the address
            // check above: fail where somebody can fix it. A visitor rewriting this in the snapshot
            // meets the same rule silently, one method down.
            throw new InvalidArgumentException(
                'visual-feedback: the recipient mount prop must be `mail.to` or listed in '
                .'visual-feedback.mail.allowed_recipients. It decides where a report is sent, so '
                .'the permitted set is declared rather than trusted from the page.'
            );
        }

        $this->recipient = $recipient;
        $this->withScreenshot = $withScreenshot;
        // `ui.trigger = inline` is documented as "no modal; the form is part of the page", and it
        // has to actually do that, so it also supplies the default shape here. Read only as a
        // comparison against `'fab'` that decides whether to render the floating button, it
        // would make `inline` and `none` byte-for-byte identical: both would suppress the button
        // and leave a modal with no way to open it, a widget nobody can reach.
        //
        // The mount prop still wins, so a host placing two widgets on one page can mix them; the
        // config only supplies the default. Hence a NULL default rather than 'modal' — with a
        // string default there is no way to tell "not passed" from "passed modal".
        $this->mode = $this->aShapeThisWidgetRenders($mode);
        $this->availableCategories = array_values(array_filter($categories, is_string(...)));
        $this->context = array_values(array_filter($context, is_array(...)));
        $this->fields = $fields;
        $this->notice = $notice !== null && trim($notice) !== '' ? $notice : null;
        $this->sealMountProps();

        // A widget that shows a signed-in reporter the identity fields fills them from the account,
        // so the reporter changes what they want to and leaves the rest.
        if ($this->identityOfSignedIn()) {
            $signedIn = app(ResolvesReporter::class)->resolve();

            if (! $signedIn->isGuest) {
                $this->guestName ??= $signedIn->name;
                $this->guestEmail ??= $signedIn->email;
            }
        }
        $this->category = $this->firstCategory();
        // The inline widget is open from the moment it renders, so mount is its open. The open
        // listener is modal-only, and the one other stamp an inline widget gets is the first focus
        // into its form, which markInlineOpened() turns into an anchor only where this session holds
        // none: a page a full-page cache served was mounted in another session. A modal is not
        // open at mount: markOpened() stamps it when the panel actually opens.
        //
        // The difference is not cosmetic. Stamping every mount would put a second-resolution
        // timestamp into the rendered markup of every page carrying the widget, so the same page
        // would be byte-different from one second to the next — enough to defeat any full-page
        // cache or ETag a host puts in front of it. A modal that is never opened renders
        // identically all day.
        //
        // This moves with the abuse floor, not before it: BuiltinAbuseGate refuses a submission
        // that carries no open time while the trap is armed, so the unstamped modal is refused
        // rather than exempted.
        //
        // It is a server-held stamp rather than a property on this component. A `#[Locked]`
        // property throws when a request writes it, before any method here runs, and a widget
        // living in the layout met that as an uncatchable 419 on ordinary navigation. Held here it
        // is neither readable nor writable from the browser -- a stronger guarantee than the lock,
        // which only ever stopped the write while the value traveled to the client anyway.
        $this->mode === 'inline'
            ? app(FormOpenedAt::class)->stamp($this->anchorKey(), Carbon::now()->getTimestamp())
            // A modal is not open at mount, and a stamp another widget left in this session would
            // let it pass a trap it never faced.
            : app(FormOpenedAt::class)->forget($this->anchorKey());
    }

    /**
     * The key this widget's open-time anchor is stored under.
     *
     * Livewire declares `getId()` untyped, so this is where the value becomes a string — checked
     * rather than cast, because a cast turns "it is a string" from something the code establishes
     * into something the code assumes, and the assumption is the part that rots.
     *
     * The fallback is the class name. A component whose id is not a string is one Livewire never
     * registered — a hand-constructed instance, or a future version that mints something else —
     * and two such instances sharing one anchor is a better failure than a TypeError on a public
     * page. It errs strict either way: a shared anchor only ever moves the trap's start forward.
     */
    private function anchorKey(): string
    {
        $id = $this->getId();

        return is_string($id) ? $id : static::class;
    }

    /**
     * The server-held open time as an instant, or null when this widget was never opened.
     *
     * A method rather than a ternary in the argument list, and the reason is coverage rather than
     * taste. A three-line ternary puts `: null` on a line of its own, that line holds the
     * constant null as its whole value, and a constant compiles to no opcode — a coverage driver
     * never records it, PHPUnit counts it as executable, and no test can ever cover it, so it
     * reads as a missing test.
     */
    private function formOpenedAt(): ?DateTimeImmutable
    {
        $openedAt = app(FormOpenedAt::class)->for($this->anchorKey());

        return $openedAt === null ? null : new DateTimeImmutable('@'.$openedAt);
    }

    /**
     * Re-anchor the time trap to the moment the modal opened, from the server clock.
     *
     * Anchoring at mount alone is inert for the deployment this package documents: a widget
     * kept alive in `@persist` across `wire:navigate` mounts once, at page load. The trap
     * would then measure "time since the visitor arrived on the site" — anyone who read a
     * page for a few seconds before opening the form clears `min_fill_seconds` without ever
     * having seen it, which is exactly the bot behavior it exists to catch.
     *
     * The stamp is held server-side, so this action is the only thing that can move it and it
     * only ever moves it to the server's own time — a client can call it, but calling it is
     * indistinguishable from opening the form, and every call makes the trap stricter.
     *
     * It renders the widget like any other round trip, and the first time that render is what brings a
     * modal its form: the first response of a page leaves the form out (see `formRendered`). A renderless
     * open would save the later renders, but below Livewire 4.4.0 a renderless call skips the render of
     * every call batched with it, and this package supports Livewire from 4.3.0.
     */
    public function markOpened(): void
    {
        app(FormOpenedAt::class)->stamp($this->anchorKey(), Carbon::now()->getTimestamp());

        $this->formRendered = true;
    }

    /**
     * Anchor the time trap of an inline widget at the first focus into its form, where this
     * session holds no anchor for it.
     *
     * An inline widget anchors itself at mount, and mount runs in the session that rendered the
     * page. A page a full-page cache served was rendered for someone else, so the visitor's session
     * holds no anchor, the trap refuses every submission from it as one that cannot say when its
     * form was opened, and the visitor sees the decoy success while nothing arrives. The first
     * focus is the earliest moment this session hears that the form is in use.
     *
     * It never moves an anchor that is there. Re-anchoring an inline widget under someone
     * mid-sentence is what keeps the open listener modal-only, so a call over an existing anchor
     * changes nothing, and a client calling it can do no more than its first focus would. A modal
     * is anchored by markOpened() alone.
     *
     * Renderless, unlike markOpened(), and the difference is when each one runs. markOpened() runs
     * as the panel opens, before the reporter does anything in it. This runs at the first focus,
     * which is the moment the reporter starts to act, and a render then morphs the form under that
     * first key or click: removing an attachment by keyboard in WebKit left the list empty and the
     * focus on the body. The cost markOpened() avoids, a renderless call skipping the render of a
     * call batched with it below Livewire 4.4.0, needs a second call in the same tick as the focus,
     * and a focus and the action after it are two events.
     */
    #[Renderless]
    public function markInlineOpened(): void
    {
        $anchors = app(FormOpenedAt::class);

        if ($this->mode !== 'inline' || $anchors->for($this->anchorKey()) !== null) {
            return;
        }

        $anchors->stamp($this->anchorKey(), Carbon::now()->getTimestamp());
    }

    /**
     * Livewire's upload handshake, answered only for a property this form takes.
     *
     * Livewire signs an upload address for whatever property a request names and checks only that
     * the method exists. A widget whose form takes no file and no screenshot would hand every
     * visitor an address to store files under until it expires, so such a request is answered
     * with 403 before an address exists.
     *
     * @param  array<int, array<string, mixed>>  $fileInfo
     */
    #[Renderless]
    public function _startUpload(string $name, array $fileInfo, bool $isMultiple): void
    {
        $this->refuseAnUploadTheFormDoesNotTake($name);

        $this->startLivewireUpload($name, $fileInfo, $isMultiple);
    }

    /**
     * The end of the handshake, with the same check: an address handed out before the host
     * switched uploads off stays valid until it expires.
     *
     * @param  mixed  $tmpPath  the temporary path or paths Livewire's upload endpoint answered, as the browser hands them back
     */
    public function _finishUpload(string $name, mixed $tmpPath, bool $isMultiple, bool $append = true): void
    {
        $this->refuseAnUploadTheFormDoesNotTake($name);

        $this->finishLivewireUpload($name, $tmpPath, $isMultiple, $append);
    }

    /**
     * Real-time upload perimeter: every uploaded file is validated the moment it lands
     * (not only at submit), against the MIME allowlist and byte cap derived from config
     * via the AttachmentPolicy, the count against max_files and the sum against
     * max_total_size. An unacceptable file surfaces an error immediately instead of riding
     * to the submit.
     *
     * A refused upload is dropped from the component here, as updatedScreenshot() drops a
     * refused capture. Livewire appends an upload to the property before this hook runs, and the
     * validation error does not take it back out, so without the drop the property would keep
     * every file it was sent and max_files would bound the error message rather than the uploads
     * a submit stores. What stays is the files that pass on their own, in the order they came, up
     * to the count and the total the policy allows.
     */
    public function updatedAttachments(): void
    {
        $policy = app(AttachmentPolicy::class);

        try {
            $this->validate([
                'attachments' => ['array', 'max:'.$policy->maxFiles()],
                'attachments.*' => ['file', 'mimes:'.$policy->ruleExtensions(), 'max:'.$policy->maxFileKilobytes()],
            ], $this->uploadRefusals($policy), $this->uploadNames());

            $refusal = $this->uploadCapsRefusal($policy);

            if ($refusal !== null) {
                throw ValidationException::withMessages(['attachments' => $refusal]);
            }
        } catch (ValidationException $exception) {
            $this->attachments = $this->attachmentsWithinThePerimeter($policy);

            throw $exception;
        }
    }

    /**
     * A file picked on its own joins the queued attachments, which then answer to the same
     * perimeter as a pick of several: what does not fit is dropped, and the reporter is told.
     * The slot is emptied first, so the next pick starts from nothing.
     */
    public function updatedAttachmentUpload(): void
    {
        $upload = $this->attachmentUpload;
        $this->attachmentUpload = null;

        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        $this->attachments[] = $upload;

        $this->updatedAttachments();
    }

    /** Remove one queued attachment by index — bounds-checked, never trusting the client index. */
    public function removeAttachment(int $index): void
    {
        if (array_key_exists($index, $this->attachments)) {
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    /**
     * Real-time perimeter for the captured screenshot: it must be a PNG within the byte
     * cap the moment it lands, so a tampered upload dies at the endpoint, not only at
     * submit (where the ScreenshotValidator re-checks it server-side).
     *
     * A refused capture is dropped from the component here, and that is not cosmetic. The
     * property used to keep the rejected file: `discard()` and `retake()` only reset the Alpine
     * state machine in the browser, so nothing on the client could clear it, and the next submit
     * stored the refused capture, had the ScreenshotValidator refuse it a second time, and
     * rejected the whole report. The reporter was left with a widget that looked empty and a
     * submission that failed on a screenshot they could not see — the "capture -> reject loop
     * with no way out" the shipped config warns about, one layer down.
     *
     * The clear has to run before the exception leaves this method, which is why the validation
     * is caught and re-thrown rather than left to fly: `validate()` throws on the failing line,
     * and every statement after it belongs to a path that a rejection never takes. Re-throwing
     * the same exception keeps the error bag exactly as it was — Livewire's SupportValidation
     * catches it, fills the bag and stops propagation, so the reporter still reads the perimeter's
     * own message next to the capture control.
     */
    public function updatedScreenshot(): void
    {
        $this->discardUnofferedScreenshot();

        if ($this->screenshot instanceof TemporaryUploadedFile) {
            $maxBytes = is_numeric($b = config('visual-feedback.screenshot.max_bytes')) ? (int) $b : 8 * 1024 * 1024;

            try {
                $this->validate([
                    'screenshot' => ['image', 'mimes:png', 'max:'.max(1, intdiv($maxBytes, 1024))],
                ], [
                    'screenshot.image' => (string) __('visual-feedback::messages.attachments.screenshot_invalid'),
                    'screenshot.mimes' => (string) __('visual-feedback::messages.attachments.screenshot_invalid'),
                    'screenshot.max' => (string) __('visual-feedback::messages.attachments.screenshot_too_large'),
                ]);
            } catch (ValidationException $exception) {
                $this->screenshot = null;

                throw $exception;
            }
        }
    }

    public function submit(SubmitReport $submit, ResolvesReporter $reporter): void
    {
        $this->failed = false;

        // A seal that will not open means this widget no longer knows what its host offered on the
        // page, see restoreMountProps(). It refuses before anything is stored, and the reporter is
        // told how to get a working form back. No control is marked invalid: nothing they typed is
        // wrong.
        if ($this->openTheSeal() === null) {
            $this->fail('message', (string) trans('visual-feedback::messages.validation.form_expired'));

            return;
        }

        // The master switch, read first and then used to skip every step below that costs
        // something. The verdict itself still comes from SubmitReport::handle(), which refuses on
        // the same switch, dispatches ReportRejected and names the message the reporter reads —
        // this is not a second gate, it is the widget declining to pay for a submission the
        // pipeline is certain to refuse. Settings::enabled() is a plain config read, so asking it
        // here and again there costs nothing and the two can never disagree.
        //
        // The shipped config and the pipeline's own docblock both promise that a disabled package
        // "refuses every request before it touches a rate limiter, a cache or a disk", and with an
        // upload attached that was false: the stores below ran unconditionally, so a submission
        // into a switched-off widget copied up to five attachments plus the capture onto the
        // permanent disk and only then did the pipeline read `visual-feedback.enabled`. Nothing
        // accumulated — the rejection discards them again — but an attacker paid a write and a
        // delete per request, on S3 a billed PUT and DELETE, against a form the operator had
        // turned off, and `/livewire/update` carries no throttle in front of it.
        $enabled = $this->settings()->enabled();

        // A field the host switched off contributes nothing, even if a value reached the
        // component. Livewire properties are writable from the browser, so a crafted request can
        // set `guestEmail` on a form that never rendered an email box; dropping it here means the
        // off state is a property of the submission rather than of the markup.
        $reporterDto = $reporter->resolve(
            $this->fieldEnabled('name') ? $this->guestName : null,
            $this->fieldEnabled('email') ? $this->guestEmail : null,
            $this->fieldEnabled('phone') ? $this->guestPhone : null,
        );

        // A signed-in reporter in a widget that shows them the identity fields: the account stays
        // the reporter, and a changed name or address is where the reply goes.
        if (! $reporterDto->isGuest && $this->identityOfSignedIn()) {
            $reporterDto = $reporterDto->withContact(
                $this->fieldEnabled('name') ? $this->guestName : null,
                $this->fieldEnabled('email') ? $this->guestEmail : null,
                $this->fieldEnabled('phone') ? $this->guestPhone : null,
            );
        }

        // A guest must acknowledge the privacy notice, when one is configured, before submitting.
        //
        // Behind the switch for the "cache" half of that promise: `privacy.source = legal-consent`
        // resolves the notice by reading the published document through the bridge, and a disabled
        // package has no business reading anything. A guest who has not acknowledged gets the
        // operator's "the form is off" instead of a privacy error, which is the more accurate of
        // the two answers anyway — the acknowledgment is not what stopped the report.
        if ($enabled && ! $this->privacyAcknowledged && app(PrivacyNotice::class)->askedOf($reporterDto->isGuest, $this->instance)) {
            // Named like every other failure: it is a rejection the reporter can act on
            // immediately.
            $this->fail('privacy', (string) trans('visual-feedback::messages.validation.privacy_required'), invalid: true);

            return;
        }

        // A capture waiting in the preview stops the submit and says which of the two ways out
        // there is. Without this the report would go without it, silently, and the reporter would
        // read a success message — the most expensive shape of that failure, because a screenshot is
        // taken precisely when words were not enough.
        //
        // Behind `$enabled` like everything above it, and behind the same condition that
        // renders the capture UI. `screenshotPending` is client-set and survives a config change:
        // a host who switches `screenshot.strategy` to `off` while a widget is open would
        // otherwise leave that reporter unable to submit at all, refused over a control the page
        // no longer shows and offering an Attach button that is not there.
        //
        // No control is marked invalid: the reporter typed nothing wrong, and there is nothing to
        // correct — there is a decision to make.
        if ($enabled && $this->screenshotPending && $this->screenshotEnabled()) {
            $this->fail('screenshot', (string) trans('visual-feedback::messages.validation.screenshot_not_attached'));

            return;
        }

        // Before anything reads it: the stage below, the caps and the store.
        $this->discardUnofferedScreenshot();

        // Sanitize the untrusted client metadata first, then fold in the capture stage. It is
        // added after sanitization and off the client-controlled allowlist, so the browser cannot
        // put anything but `native` or `dom` there, and it only rides when a screenshot was
        // attached. Which of the two it says is still the browser's word, not a proof.
        $metadata = app(MetadataSanitizer::class)->sanitize($this->metadata, request()->userAgent(), $this->urlQuery);

        if ($this->screenshot instanceof TemporaryUploadedFile && in_array($this->screenshotStage, ['native', 'dom'], true)) {
            $metadata['capture_method'] = $this->screenshotStage;
        }

        if ($this->screenshot instanceof TemporaryUploadedFile && $this->screenshotEdited === true) {
            $metadata['screenshot_edited'] = true;
        }

        // Which published notice this acknowledgment belongs to. Added after sanitization, from a
        // server-side read — the reporter's browser never sends any of it, and MetadataSanitizer
        // strips the reserved prefix unconditionally so it cannot be forged even if a consuming
        // application adds one of these keys to `metadata.collect`.
        //
        // Read at submit, not carried from render: component state makes a round trip through the
        // browser, and provenance that the client could return is not provenance. The README names
        // the consequence — publish a new version while a widget is open and the recorded version
        // is the newer one — and, like the acknowledgment check above, not read at all while the
        // package is switched off, because with the legal-consent source this is the second call
        // that reaches for a published document.
        //
        // Gated on the same condition that renders the notice, not on `$enabled` alone. It was
        // the looser test, so an authenticated reporter — who is not shown the block where the
        // widget asks guests only, because `render()` asks for the wording behind `$privacyAsked` — had
        // `privacy_notice_key/locale/version/fingerprint` merged into their report anyway. The
        // maintainer then read a provenance record for a notice nobody displayed, in the mail's
        // technical-details table, in the database row and in the webhook payload. A guest with
        // `privacy.url` unset got the same, for the same reason.
        //
        // Provenance for a document that was never on screen is worse than no provenance: it is
        // the one field on the report that claims to record what the reporter saw.
        $metadata = $enabled && app(PrivacyNotice::class)->askedOf($reporterDto->isGuest, $this->instance)
            ? array_merge($metadata, app(PrivacyNotice::class)->wording()?->toMetadata() ?? [])
            : $metadata;

        // Hoisted out of the argument list so the paths still exist after the call. Evaluated
        // inline, they would put the files on the permanent disk before the abuse floor has run,
        // and nothing would know where they are once it rejects.
        //
        // Behind the master switch as well, and this is the step the promise is really about:
        // storing is the only thing in this method that writes.
        //
        // The free half of the abuse floor runs first, and the full gate stays where it is: calling
        // `check()` here would burn a second rate-limit token against the reporter's own quota, and
        // splitting `handle()` into two public phases would put a seam into the one
        // transport-agnostic entrance a second adapter could call in the wrong order.
        //
        // What can move is the part of that floor that costs nothing to ask. `silentFloor()` is the
        // honeypot and the time trap: no cache, no disk, no network, no token — and exactly the
        // arms a bot trips. Asking them here means a rejected bot attempt writes nothing, where
        // asking them later would write up to five attachments and a screenshot and discard them
        // after. On a remote disk those are real PUT requests, paid for before any protection has
        // run.
        //
        // A gate that is not this one keeps the ordinary order: the early call is deliberately not
        // part of the `AbuseGate` contract, because a third-party gate may have nothing that is
        // free to evaluate, and requiring it would make the promise an interface cannot keep.
        // It skips the write, not the submission, and that distinction is the whole design.
        // Returning early here would also skip `handle()` — and with it the rejection event a host
        // listens to, the decoy-success decision, and the mapping of the failure onto a field. A
        // host counting honeypot hits would stop seeing them, which is a worse defect than
        // the cost this saves. So the pipeline runs exactly as it would without the early check and
        // reaches the same verdict;
        // only the files are not there to be written and discarded again.
        // The floor is asked directly, not the gate the container hands out, and both halves of
        // that are deliberate.
        //
        // Asking `app(AbuseGate::class)` and testing `instanceof BuiltinAbuseGate` would not do:
        // that binding returns the manager, so the test would be false in every installation and
        // the whole optimization dead code, with nothing about it visible in behavior. A widget
        // that skips no write looks exactly like one whose early floor never rejects.
        //
        // Resolving the floor itself keeps this independent of what a host layered on top. The
        // floor is what the manager runs first and whose rejection it calls final, so an attempt
        // rejected here is rejected by the full gate too, by the same arm for the same reason. A
        // host that replaced the binding entirely still gets this ordering, which is correct:
        // this is an optimization for the gate this package ships, not a promise about someone else's.
        $attempt = new ReportAttempt(
            reporter: $reporterDto,
            honeypot: $this->feedbackReference,
            ipAddress: request()->ip(),
            formOpenedAt: $this->formOpenedAt(),
            // The same clock the open time was stamped with (markOpened), so the elapsed time is
            // measured on one clock: a moved test clock and the wall clock would disagree by the move.
            submittedAt: Carbon::now()->toImmutable(),
            challenge: $this->challenge,
            widget: $this->instance,
            widgetRateLimit: $this->rateLimit,
        );
        $floor = app(BuiltinAbuseGate::class);

        // Every refusal that is certain before the store is asked before the store, and the
        // honeypot and the time trap are only the first two. A guest on a sign-in-only
        // installation is refused by handle() whatever they send, and so is a sender whose rate
        // limit is already spent. Asked after the store, a script that passes the free arms on
        // purpose could repeat the same queued uploads up to fifty calls a request, each one a
        // write and a delete per file, on S3 a billed PUT and DELETE, with `/livewire/update`
        // unthrottled in front of it. WidgetAvailability is the master switch and the sign-in
        // switch in one question, and limitAlreadySpent() reads the limiter without taking a
        // token. Neither decides anything here: handle() still runs and reaches the refusal
        // itself, with its event and its message.
        $storeIsWorthIt = ! $floor->silentFloor($attempt)->rejected()
            && app(WidgetAvailability::class)->forThisRequest()
            && ! $floor->limitAlreadySpent($attempt);

        // Uploads over the caps are refused here, because handle() cannot see them without the
        // store: it reads the stored paths, and storing them is the cost being avoided. The
        // perimeter in updatedAttachments() keeps a reporter's own uploads within the caps, so
        // only a request that wrote the property past it reaches this, and it is answered as the
        // AttachmentValidator would answer it after the store.
        // A held upload whose temporary file is gone is answered at its field, and what the reporter
        // wrote stays in the form. Livewire deletes temporary uploads older than a day whenever any
        // component finishes an upload, and an application may clear them sooner, so a form left open
        // overnight reached the caps and the stores below with a file that was no longer there:
        // reading its size threw, storing it threw, and the reporter lost the text to a 500.
        $expired = $storeIsWorthIt ? $this->dropExpiredUploads() : null;

        if ($expired !== null) {
            $this->fail($expired['field'], $expired['message'], invalid: true);

            return;
        }

        $capsRefusal = $storeIsWorthIt ? $this->uploadCapsRefusal(app(AttachmentPolicy::class)) : null;

        if ($capsRefusal !== null) {
            event(new ReportRejected(RejectionReason::Validation, $capsRefusal));
            $this->fail('files', $capsRefusal, invalid: true);

            return;
        }

        $attachmentPaths = $storeIsWorthIt ? $this->storeAttachments() : [];
        $screenshotPath = $storeIsWorthIt ? $this->storeScreenshot() : null;

        $result = $submit->handle(new SubmissionInput(
            category: $this->category,
            subject: $this->subject,
            message: $this->message,
            reporter: $reporterDto,
            mode: $this->mode,
            context: app(ContextRegistry::class)->collect($this->instanceContext()),
            metadata: $metadata,
            attachmentPaths: $attachmentPaths,
            screenshotPath: $screenshotPath,
            honeypot: $this->feedbackReference,
            ipAddress: request()->ip(),
            formOpenedAt: $this->formOpenedAt(),
            recipient: $this->recipient,
            challenge: $this->challenge,
            // Exactly the keys the picker rendered, so the validator cannot disagree with it.
            // `array_map` because PHP converts a numeric-string array key to an int on write:
            // a configured `['101', '102']` comes back out of `array_keys()` as `[101, 102]`,
            // and the pipeline's allowlist is a list of strings. The keys were strings going in
            // — `categoryOptions()` filters on `is_string($key)` — so casting them back is a
            // restoration rather than a widening.
            allowedCategories: array_map(strval(...), array_keys($this->categoryOptions())),
            // The form as this widget rendered it, so the validator judges the fields the reporter
            // was shown rather than the configured ones: the `fields` prop wins over both.
            fieldModes: [
                'subject' => $this->fieldMode('subject'),
                'name' => $this->fieldMode('name'),
                'email' => $this->fieldMode('email'),
                'phone' => $this->fieldMode('phone'),
            ],
            instance: $this->instance,
            messageMaxLength: $this->messageMaxLength,
            rateLimit: $this->rateLimit,
            categoryLabel: $this->texts['category'] ?? null,
            identityOfSignedIn: ! $reporterDto->isGuest && $this->identityOfSignedIn(),
        ));

        // Reclaim the files of a submission that produced no report.
        //
        // Keyed on `accepted`, not on `showsSuccess`: a honeypot hit shows the decoy success and
        // stores nothing, so keying on the UI flag would leak exactly the files a bot uploads.
        // That is the case this matters for — a public form, and an attacker who fails the floor
        // on purpose while the disk fills.
        //
        // The age-based orphan sweep would eventually reclaim these, but "eventually" is a nightly
        // command a consumer has to schedule, and a bot does not wait for it.
        if (! $result->accepted) {
            $this->discardStoredFiles($screenshotPath === null ? $attachmentPaths : [$screenshotPath, ...$attachmentPaths]);
        }

        if ($result->showsSuccess) {
            $this->submitted = true;

            return;
        }

        // The field the pipeline named, mapped from its domain key to this widget's own. An
        // unmapped key falls back to the message box rather than pointing nowhere.
        $failure = $result->failure;

        $this->fail(
            $failure instanceof ValidationFailure ? self::FIELD_OF_KEY[$failure->field] ?? 'message' : ('message'),
            $failure->message ?? $this->refusalLine($result),
            // Only a real validation rejection marks a control invalid. `Disabled` fabricates a
            // failure on `message` to carry the operator's line, and a rate limit or a listener
            // veto name no field at all -- all three land on the message box as a focus target,
            // and none of them means the reporter typed something wrong.
            invalid: $result->rejectionReason === RejectionReason::Validation,
        );

        // A challenge token goes to its provider once, whatever the answer, and the abuse check runs
        // before validation, so a failed attempt has usually spent it. The challenge is cleared and
        // the widget is told to re-arm, as between two reports: the next attempt would otherwise send
        // the spent token and fail for that alone.
        if ($this->challenge !== []) {
            $this->challenge = [];
            $this->dispatch('visual-feedback:challenge-reset');
        }
    }

    /**
     * The sentence for a refusal the pipeline gave no words to: a rate limit says when the reporter
     * may send again, a failed challenge says to try it again, and anything else is this widget's
     * own failure line where it has one, or null for the catalog's.
     *
     * The minutes are rounded up, so the sentence never names a moment before the pot is free.
     */
    private function refusalLine(SubmissionResult $result): ?string
    {
        return match ($result->rejectionReason) {
            // A refusal for the limit without a wait is a counter the gate could not read, with `abuse.on_error` set
            // to `closed`: no limit the reporter reached, so it says the general sentence and names no wait.
            RejectionReason::RateLimited, RejectionReason::GlobalRateLimited => $result->retryAfter !== null
                ? WidgetTexts::line($this->texts, 'rate_limited', ['minutes' => max(1, (int) ceil($result->retryAfter / 60))])
                : ($this->texts['error'] ?? null),
            RejectionReason::ChallengeFailed => WidgetTexts::line($this->texts, 'challenge_failed'),
            default => $this->texts['error'] ?? null,
        };
    }

    /**
     * The longest message this widget accepts: its own length where it asks for less than the
     * configuration, otherwise the configured one. SubmitReport reads the same pair.
     */
    private function messageMaxLengthHere(): int
    {
        $configured = is_numeric($max = config('visual-feedback.fields.message.max_length')) ? (int) $max : 50_000;

        return $this->messageMaxLength !== null ? min($configured, $this->messageMaxLength) : $configured;
    }

    /** The attachment caps as one sentence, pluralized on the file count. */
    private function attachmentLimitLine(): string
    {
        $policy = app(AttachmentPolicy::class);

        return trans_choice(
            'visual-feedback::messages.widget.attachment_limit',
            $policy->maxFiles(),
            ['count' => $policy->maxFiles(), 'size' => $policy->maxFileSizeForHumans()],
        );
    }

    /**
     * One sentence per labeled field of the WireKit form: what the field is for and, where the
     * submission holds it to a length, that length. The lengths are read the way SubmitReport
     * reads them, from the same keys with the same defaults, and every sentence is a catalog
     * line a host can override.
     *
     * @return array<string, string>
     */
    private function fieldHelp(): array
    {
        $limit = static function (string $field, int $default): string {
            $value = config("visual-feedback.fields.{$field}.max_length");

            return WidgetTexts::count(is_numeric($value) ? (int) $value : $default);
        };

        return [
            'name' => (string) trans('visual-feedback::messages.widget.help.name', ['max' => $limit('name', 150)]),
            'email' => (string) trans('visual-feedback::messages.widget.help.email', ['max' => $limit('email', 254)]),
            'phone' => (string) trans('visual-feedback::messages.widget.help.phone', ['max' => $limit('phone', 32)]),
            'category' => (string) trans('visual-feedback::messages.widget.help.category'),
            'subject' => (string) trans('visual-feedback::messages.widget.help.subject', ['max' => $limit('subject', 150)]),
            'message' => (string) trans('visual-feedback::messages.widget.help.message', ['max' => WidgetTexts::count($this->messageMaxLengthHere())]),
            'attachments' => (string) trans('visual-feedback::messages.widget.help.attachments'),
        ];
    }

    /**
     * Domain validation key → the widget field the reporter sees. The pipeline speaks in its own
     * keys (`guest_email`); the view needs the control (`email`).
     */
    private const array FIELD_OF_KEY = [
        'category' => 'category',
        'subject' => 'subject',
        'message' => 'message',
        'guest_name' => 'name',
        'guest_email' => 'email',
        'guest_phone' => 'phone',
        'attachments' => 'files',
        'screenshot' => 'files',
    ];

    /**
     * Whether this widget shows the capture UI.
     *
     * The per-instance switch wins outright. Otherwise the default is modal-only: an inline
     * widget is part of a page — a contact form in a footer — and a screenshot button there
     * invites a capture of a page the reporter is not reporting on.
     */
    private function screenshotEnabled(): bool
    {
        if (config('visual-feedback.screenshot.strategy') === 'off') {
            return false;
        }

        return $this->withScreenshot ?? $this->mode === 'modal';
    }

    /**
     * The package settings accessor.
     *
     * Resolved per call instead of held as a property: Livewire serializes a component's public
     * state between requests, and a service object is not state — holding one here would make
     * hydration carry it, or drop it without an error and leave a null on the second request.
     */
    private function settings(): Settings
    {
        return app(Settings::class);
    }

    /**
     * Take every held upload whose temporary file is gone out of the component, and name the field
     * the reporter has to look at: the screenshot where it was among them, the attachments otherwise.
     * Null while every held file is still there.
     *
     * The property is emptied rather than kept, so the next submit goes without the file or with a
     * new one, and an attachment that is still there stays queued.
     *
     * @return array{field: string, message: string}|null
     */
    private function dropExpiredUploads(): ?array
    {
        $screenshotGone = $this->screenshot instanceof TemporaryUploadedFile && ! $this->screenshot->exists();

        if ($screenshotGone) {
            $this->screenshot = null;
        }

        $kept = array_values(array_filter($this->attachments, $this->stillOnDisk(...)));

        $attachmentsGone = count($kept) !== count($this->attachments);
        $this->attachments = $kept;

        return match (true) {
            $screenshotGone => ['field' => 'screenshot', 'message' => (string) trans('visual-feedback::messages.validation.screenshot_expired')],
            $attachmentsGone => ['field' => 'files', 'message' => (string) trans('visual-feedback::messages.validation.attachment_expired')],
            default => null,
        };
    }

    /**
     * Whether an attachment stays: anything but a temporary upload, and a temporary upload whose file
     * is still on the disk.
     *
     * @param  mixed  $file  an entry of the attachments, as Livewire hydrated it from the browser
     */
    private function stillOnDisk(mixed $file): bool
    {
        return ! $file instanceof TemporaryUploadedFile || $file->exists();
    }

    /**
     * Record a failed submit so the view can announce it and move focus to the field it belongs to.
     *
     * `$message` is the reason in the reporter's words where the pipeline knew one. Without it the
     * view falls back to the generic line — which is what every failure used to show, whatever had
     * gone wrong.
     */
    private function fail(string $field, ?string $message = null, bool $invalid = false): void
    {
        $this->failed = true;
        $this->failedField = $field;
        // The widget's own failure line stands in for the catalog's, which the views fall back to.
        $this->failedMessage = $message ?? ($this->texts['error'] ?? null);
        $this->failedFieldInvalid = $invalid;
        $this->failureCount++;
    }

    /**
     * Clear the "you captured a screenshot but have not attached it" refusal the moment the
     * capture it refers to is gone.
     *
     * The capture module clears `screenshotPending` on every way out of the preview — discard,
     * retake and attach all reach it. The refusal it caused did not follow: `failed` and
     * `failedMessage` are set by submit and cleared by nothing short of a successful one. So a
     * reporter who pressed Send, read "attach it or discard it", and then pressed Discard was
     * left looking at an instruction to resolve something they had just resolved — the widget
     * asking for a decision that no longer exists.
     *
     * Scoped to this failure rather than clearing on any state change, and the scope is what
     * makes it safe: `failedField` is the server's own record of which refusal is on screen, so
     * an unrelated one (a rate limit, a listener veto, a bad email) is untouched. Clearing
     * broadly would erase a message the reporter still needs while they fix something else.
     *
     * `failureCount` is deliberately not decremented. It is the monotonic counter the views key
     * their focus effect on, and rolling it back would make the next failure look unchanged to
     * Alpine — the focus move would not fire, which is the defect that counter exists for.
     */
    public function updatedScreenshotPending(): void
    {
        // Read off the property rather than off a hook argument: Livewire has already cast and
        // assigned it by the time this runs, and the two sibling hooks above take no argument
        // either. A typed parameter would additionally hand a client-set value straight into a
        // TypeError.
        if ($this->screenshotPending || $this->failedField !== 'screenshot') {
            return;
        }

        $this->failed = false;
        $this->failedField = null;
        $this->failedMessage = null;
        $this->failedFieldInvalid = false;
    }

    /** Full reset so a second report (including a fresh screenshot) is possible in the same session. */
    public function resetWidget(): void
    {
        $this->reset(['category', 'subject', 'message', 'guestName', 'guestEmail', 'guestPhone', 'attachments', 'screenshot', 'screenshotStage', 'screenshotPending', 'screenshotEdited', 'metadata', 'privacyAcknowledged', 'feedbackReference', 'challenge', 'submitted', 'failed', 'failedField', 'failedMessage', 'failedFieldInvalid']);
        // reset() restores the property default — the empty string — which would put the
        // widget back into the mismatch mount() resolves. The second report must start where
        // the first one did.
        $this->category = $this->firstCategory();

        // A challenge token is single-use by construction, so carrying one into the next report
        // is worse than having none: the provider rejects a replayed token and the gate rejects a
        // reporter who did nothing wrong. Clearing it is only half the answer, though — the form
        // is removed on success (`@unless ($submitted)`), which tears the challenge region out
        // with it, and the third-party script that mounts the widget does not run again when the
        // region comes back. So the host is told, and can re-initialize.
        //
        // The event name is public API: it can be added for free today and never silently later.
        $this->dispatch('visual-feedback:challenge-reset');
    }

    /**
     * The reader dismissed the WireKit dialog: after answering Discard for the fields they changed, or with none changed.
     * The fields go back to where the report started, so the page asks nothing more before it is left. The screenshot
     * and the attachments stay, because the dialog asks only about its fields, and a capture that nobody was asked
     * about is not dropped.
     */
    public function discardEntries(): void
    {
        $this->reset(['category', 'subject', 'message', 'guestName', 'guestEmail', 'guestPhone', 'privacyAcknowledged']);
        $this->category = $this->firstCategory();
    }

    /**
     * The category the picker shows before the reporter touches it.
     *
     * The picker has no placeholder option, so a browser selects its first option and shows
     * it as chosen. With an empty string on the server, a reporter who agreed with what they
     * saw — the natural thing to do — would submit an empty category and be told "Something
     * went wrong". Livewire's test harness cannot show it, because it assigns properties
     * directly and never renders a <select> for a browser to apply that default to.
     *
     * So the server adopts what the UI shows. The alternative — a placeholder option forcing
     * an explicit choice — is a product decision with a seven-locale string behind it; this is
     * the part that is a defect.
     */
    private function firstCategory(): string
    {
        return (string) (array_key_first($this->categoryOptions()) ?? '');
    }

    /**
     * Delete files stored for a submission that produced no report.
     *
     * Deliberately best-effort and silent: this runs on a path that is already a rejection, and a
     * disk error here must not turn a clean "your message was too long" into an exception the
     * reporter sees. What it must not do is claim success — the orphan sweep still walks the same
     * directory, so anything missed here is reclaimed later rather than lost.
     *
     * @param  list<string>  $paths
     */
    private function discardStoredFiles(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        $disk = app(AttachmentPolicy::class)->disk();

        try {
            $filesystem = Storage::disk($disk);
            // The answer is not read: Laravel's disks answer a refused delete with false, and a file that
            // stays is an orphan in the attachments directory, which visual-feedback:sweep-orphans deletes
            // once it is older than its cutoff.
            $filesystem->delete($paths);

            // The directory, too. `storeAttachments()` writes each file into its own
            // `<root>/<random>/` directory, and deleting the file left that directory standing
            // forever: the orphan sweep only ever yields entries where `isFile()` is true, so an
            // already-empty directory is never a candidate, and `PruneReports` / `ForgetReporter`
            // walk only directories named by a table row — which a rejected submission has not
            // got. One directory per rejected attempt, unbounded, on a public form where the
            // rejections are the bot traffic.
            app(EmptyDirectoryPruner::class)->prune(
                $filesystem,
                $paths,
                is_string($root = config('visual-feedback.attachments.directory')) ? $root : 'visual-feedback',
            );
        } catch (Throwable) {
            // Left to the orphan sweep, which exists for exactly this residue.
        }
    }

    /**
     * Answer 403 when $name is no upload property this form takes.
     *
     * The attachments and their one-file slot are taken while the attachment policy allows a
     * file, the screenshot while the capture is offered, and no other property takes an upload.
     */
    private function refuseAnUploadTheFormDoesNotTake(string $name): void
    {
        $taken = match (explode('.', $name, 2)[0]) {
            'attachments', 'attachmentUpload' => app(AttachmentPolicy::class)->maxFiles() > 0,
            'screenshot' => $this->screenshotEnabled(),
            default => false,
        };

        abort_unless($taken, 403, 'This form takes no upload there.');
    }

    /**
     * Drop an uploaded screenshot this widget does not offer.
     *
     * `screenshot` is a public upload property, so a client can fill it through Livewire's own
     * upload API whatever the page shows. With `screenshot.strategy` at `off`, `withScreenshot`
     * false, or an inline widget at its default, the upload is deleted from Livewire's temporary
     * storage and nothing of it is stored, attached or described. No message: the reporter was
     * never offered the control.
     */
    private function discardUnofferedScreenshot(): void
    {
        if ($this->screenshot instanceof TemporaryUploadedFile && ! $this->screenshotEnabled()) {
            $this->forgetTemporaryUpload($this->screenshot);
            $this->screenshot = null;
        }
    }

    /**
     * The labels of the four fields an operator switches between optional and required. Each label
     * carries the note that the field may be left empty; a required field's label drops it, and the
     * views put the star the form's legend explains in its place.
     *
     * @param  list<string>  $requiredFields
     * @return array<string, string>
     */
    private function fieldLabels(array $requiredFields): array
    {
        $labels = [
            'subject' => (string) trans('visual-feedback::messages.widget.subject_label'),
            'name' => (string) trans('visual-feedback::messages.widget.name_label'),
            'email' => (string) trans('visual-feedback::messages.widget.email_label'),
            'phone' => (string) trans('visual-feedback::messages.widget.phone_label'),
        ];

        foreach ($labels as $field => $label) {
            if (in_array($field, $requiredFields, true)) {
                $labels[$field] = FieldLabel::withoutOptionalMarker($label);
            }
        }

        return $labels;
    }

    /**
     * Delete a temporary upload together with the metadata file Livewire writes beside it. That
     * file carries the client's original file name, and TemporaryUploadedFile::delete() removes
     * only the upload itself.
     */
    private function forgetTemporaryUpload(TemporaryUploadedFile $upload): void
    {
        /** @var Filesystem $storage */
        $storage = FileUploadConfiguration::storage();
        /** @var string $metadataFile */
        $metadataFile = FileUploadConfiguration::path($upload->getFilename().'.json');

        // The answer is not read, of either delete: what stays is a temporary upload, which Livewire's
        // own cleanup of old uploads in its temporary directory removes.
        $upload->delete();
        $storage->delete($metadataFile);
    }

    /**
     * Store the captured screenshot to the configured private disk under its own random
     * subdir, returning its path (or null when there is no screenshot). The
     * TemporaryUploadedFile never travels past this component.
     */
    private function storeScreenshot(): ?string
    {
        if (! $this->screenshot instanceof TemporaryUploadedFile) {
            return null;
        }

        $disk = app(AttachmentPolicy::class)->disk();
        // Through the policy, not off the raw config. The policy trims slashes and maps an empty
        // string onto the default; a raw read accepts `''` as a directory, and the screenshot then
        // lands at `/screenshots/...` while the orphan sweep walks `visual-feedback/` and the
        // uploads sit under it. The file becomes unreachable to the only thing that would ever
        // reclaim it — permanently, and silently, because nothing errors.
        //
        // AttachmentPolicy::directory()'s own docblock records this exact bug being fixed once
        // before, across three readers. This method was the fourth and was missed.
        $directory = app(AttachmentPolicy::class)->directory();
        $subdir = pathinfo($this->screenshot->hashName(), PATHINFO_FILENAME);

        $stored = $this->screenshot->storeAs($directory.'/screenshots/'.$subdir, 'screenshot.png', ['disk' => $disk]);

        return is_string($stored) ? $stored : null;
    }

    /**
     * The refusal the AttachmentValidator would reach on the queued uploads by their count or their
     * total size, or null. Read from the temporary files, so it is answered before anything is
     * written.
     */
    private function uploadCapsRefusal(AttachmentPolicy $policy): ?string
    {
        $files = [];

        foreach ($this->attachments as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $files[] = $file;
            }
        }

        if (count($files) > $policy->maxFiles()) {
            return trans_choice('visual-feedback::messages.attachments.too_many', $policy->maxFiles(), ['max' => $policy->maxFiles()]);
        }

        $total = 0;

        foreach ($files as $file) {
            $total += $file->getSize();
        }

        return $total > $policy->maxTotalBytes()
            ? (string) __('visual-feedback::messages.attachments.total_too_large', ['max' => $policy->megabytesFor($policy->maxTotalBytes())])
            : null;
    }

    /**
     * The queued uploads that pass the perimeter on their own, in the order they came, up to the
     * count and the total the policy allows.
     *
     * @return list<TemporaryUploadedFile>
     */
    private function attachmentsWithinThePerimeter(AttachmentPolicy $policy): array
    {
        $rules = ['file', 'mimes:'.$policy->ruleExtensions(), 'max:'.$policy->maxFileKilobytes()];
        $kept = [];
        $total = 0;

        foreach ($this->attachments as $file) {
            if (! $file instanceof TemporaryUploadedFile || count($kept) >= $policy->maxFiles()) {
                continue;
            }

            $size = $file->getSize();

            if ($total + $size <= $policy->maxTotalBytes() && Validator::make(['file' => $file], ['file' => $rules])->passes()) {
                $kept[] = $file;
                $total += $size;
            }
        }

        return $kept;
    }

    /**
     * The perimeter's refusals in the words the AttachmentValidator uses after a store, so a reporter
     * reads the same sentence for the same refusal in every locale the package ships, whatever the host
     * keeps under `validation.*`.
     *
     * @return array<string, string>
     */
    private function uploadRefusals(AttachmentPolicy $policy): array
    {
        $invalidType = (string) __('visual-feedback::messages.attachments.invalid_type', ['name' => ':attribute']);

        return [
            'attachments.max' => trans_choice('visual-feedback::messages.attachments.too_many', $policy->maxFiles(), ['max' => $policy->maxFiles()]),
            'attachments.*.file' => $invalidType,
            'attachments.*.mimes' => $invalidType,
            'attachments.*.max' => (string) __('visual-feedback::messages.attachments.too_large', [
                'name' => ':attribute',
                'max' => $policy->megabytesFor($policy->maxFileBytes()),
            ]),
        ];
    }

    /**
     * Each queued upload under the name it was uploaded with, which is how its refusal names it.
     *
     * @return array<string, string>
     */
    private function uploadNames(): array
    {
        $names = [];

        foreach ($this->attachments as $index => $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $names["attachments.{$index}"] = $file->getClientOriginalName();
            }
        }

        return $names;
    }

    /**
     * Store each queued upload to the configured private disk under its own random subdir
     * (so two files with the same name never collide), keeping the sanitized client name as
     * the readable basename — which is also the mail attachment name. Returns only paths;
     * the TemporaryUploadedFile never travels onward.
     *
     * The basename stays the reporter's, the extension does not. `guessExtension()` resolves it
     * from the server-sniffed MIME — the same value Livewire's `mimes:` perimeter just accepted
     * the file on — so the stored key and the mail attachment say the same thing about the bytes
     * that every check in the package does. With the client's whole string as the name, a valid
     * PNG uploaded as `report.html` would pass the perimeter on its content, pass the
     * AttachmentValidator's finfo re-check on its content, and then land in the maintainer's
     * inbox as `report.html` — a document their browser will happily execute once they save and
     * open it, from a mail that appears to come from their own tooling. This is the same defense
     * storeScreenshot() has two methods up, where the name is fixed at `screenshot.png`.
     *
     * @return list<string>
     */
    private function storeAttachments(): array
    {
        $disk = app(AttachmentPolicy::class)->disk();
        $directory = app(AttachmentPolicy::class)->directory();
        $sanitizer = app(FilenameSanitizer::class);

        $paths = [];

        foreach ($this->attachments as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $name = $sanitizer->sanitize($file->getClientOriginalName(), $file->hashName(), $file->guessExtension());
                $subdir = pathinfo($file->hashName(), PATHINFO_FILENAME);
                $stored = $file->storeAs($directory.'/'.$subdir, $name, ['disk' => $disk]);

                if (is_string($stored)) {
                    $paths[] = $stored;
                }
            }
        }

        return $paths;
    }

    /**
     * The configured challenge view, or null — and a warning rather than silence when it is
     * configured and missing.
     *
     * `@includeIf` renders nothing for a view that does not exist, which is the correct template
     * behavior and the wrong operational one. A host who typos the view name gets a form with no
     * challenge in it, a gate that rejects every reporter for a token that could never be
     * produced, and — because a rejection is silent by default — a decoy success screen while
     * every report is lost. Nothing anywhere would say why.
     *
     * This is the same misconfiguration the package already refuses to swallow one layer down:
     * AbuseGateRegistry logs when `abuse.driver` names a gate nobody registered. Two adjacent
     * settings, one typo away from the same outcome, should not answer differently.
     */
    private function resolvedChallengeView(): ?string
    {
        $view = $this->settings()->challengeView();

        if ($view === null || view()->exists($view)) {
            return $view;
        }

        app(LoggerInterface::class)->warning(
            'visual-feedback: the configured abuse challenge view does not exist — no challenge is rendered',
            ['view' => $view, 'setting' => 'visual-feedback.abuse.challenge_view'],
        );

        // Rendering the empty region would leave a wire:ignore div that says nothing to anyone.
        return null;
    }

    public function render(): View
    {
        // The master switch, drawing half. `visual-feedback.enabled` is documented in the shipped
        // config as "the widget renders nothing and the submit endpoint rejects everything", and
        // a documented switch holds only where something reads it: here, for the drawing.
        //
        // Short-circuiting here rather than inside the template covers both view trees at once —
        // the WireKit tree is a publish-time override of this same view name, so a guard written
        // in one file would be absent from the other the moment a host publishes.
        //
        // This is the cosmetic half. The one that holds is in SubmitReport::handle(), because a
        // Livewire component registered by name is reachable without the page that renders it.
        //
        // Both switches at once, through the same object the five component templates ask, so the
        // button and the form can never disagree about whether this reporter has a form. The
        // sign-in switch renders the same nothing as the master switch on purpose: a guest on an
        // authenticated-only install is not being told the form is broken, they are being shown a
        // page that has no feedback widget on it.
        if (! app(WidgetAvailability::class)->forThisRequest()) {
            return view('visual-feedback::livewire.disabled');
        }

        // Resolved once, because both are asked twice below and the second question is expensive.
        // Whether this reporter is asked for the privacy acknowledgment is the condition both view
        // trees put the whole privacy block behind (`@if ($privacyAsked)`), and the wording lookup
        // underneath it can be a database read: with `privacy.source = legal-consent` the bridge asks
        // legal-consent for the published version, which legal-consent answers from its own cache
        // once it has read it. A reporter the widget does not ask never sees the block, so the
        // condition is evaluated here instead of paying even that for a value the templates discard.
        $isGuest = app(ResolvesReporter::class)->resolve()->isGuest;
        $privacy = app(PrivacyNotice::class);
        $privacyAsked = $privacy->askedOf($isGuest, $this->instance);
        $privacyNoticeUrl = $privacyAsked ? $privacy->url() : null;
        $requiredFields = array_values(array_filter(
            ['subject', 'name', 'email', 'phone'],
            fn (string $field): bool => $this->fieldMode($field) === Settings::FIELD_REQUIRED,
        ));

        return view('visual-feedback::livewire.report-widget', [
            'categoryOptions' => $this->categoryOptions(),
            // What the reporter may attach, in words, next to the field. Built once here and
            // handed to both view trees: two trees rendering their own trans_choice would be two
            // places to keep in step, and the numbers come from the policy so they cannot drift
            // from `accept` or the server rules.
            'attachmentLimit' => $this->attachmentLimitLine(),
            // Whether the form offers a file field at all. A host that takes text only sets
            // `attachments.max_files` to 0, and the server then refuses every file: a field it
            // offered anyway would invite a pick the submit refuses, under a hint of zero files.
            'takesAttachments' => app(AttachmentPolicy::class)->maxFiles() > 0,
            // The sentence beside each labeled field of the WireKit form, built here so its numbers
            // are the ones SubmitReport validates against.
            'fieldHelp' => $this->fieldHelp(),
            // Whether the file input takes one file per pick, because Livewire stages uploads on
            // S3 here and refuses `multiple` there. Decided once for both trees.
            'uploadsOneAtATime' => FileUploadConfiguration::isUsingS3(),
            // The challenge view, or null. Resolved here for the same reason as the master switch
            // above: both view trees render this same component, so a lookup written into one
            // template would be missing from the other the moment a host publishes. Only for a
            // render that shows the form, which holds the challenge region: a modal's first
            // response leaves the form out, and a missing view is then nothing to warn about.
            'challengeView' => ($this->mode === 'inline' || $this->formRendered) ? $this->resolvedChallengeView() : null,
            // Guest identity fields show only when there is no authenticated reporter —
            // decided by the same resolver the submission uses, so the two never disagree.
            // The block itself renders while any of the three is on; each one then decides
            // for itself, so a host who wants only an email box gets only an email box.
            'showGuestFields' => ($isGuest || $this->identityOfSignedIn()) && ($this->fieldEnabled('name') || $this->fieldEnabled('email') || $this->fieldEnabled('phone')),
            // Every field answers the same question in the same vocabulary — see Settings.
            'showSubject' => $this->fieldEnabled('subject'),
            'showName' => $this->fieldEnabled('name') && ($isGuest || $this->identityOfSignedIn()),
            'showEmail' => $this->fieldEnabled('email') && ($isGuest || $this->identityOfSignedIn()),
            'showPhone' => $this->fieldEnabled('phone') && ($isGuest || $this->identityOfSignedIn()),
            // Passed to the templates so a required field can be marked as one in the markup.
            // A form that demands a value without saying so is the accessibility failure this
            // package would otherwise have shipped along with the new `required` mode.
            'requiredFields' => $requiredFields,
            // The labels of those four fields, built once for both trees: an optional one says so,
            // a required one drops the note and gets the star.
            'fieldLabels' => $this->fieldLabels($requiredFields),
            // Whether this reporter acknowledges the notice here, the one condition the block renders
            // behind and submit() demands the tick on: PrivacyNotice::askedOf(). A guest is asked
            // wherever a notice is there, a signed-in reporter where the widget asks everyone.
            'privacyAsked' => $privacyAsked,
            // The page of the notice, linked from the sentence, or null.
            'privacyNoticeUrl' => $privacyNoticeUrl,
            // The text of the notice, which the form shows beside the checkbox, or null. The host's
            // own markup, rendered as it is: it never carries what a reporter typed.
            'privacyNoticeContent' => $privacyAsked ? $privacy->content($this->instance)?->toHtml() : null,
            // The sentence for that checkbox when the source supplies one (the legal-consent
            // bridge hands over the published acknowledgment wording), else null and the views
            // fall back to this package's own lang line. Plain text, escaped by the templates:
            // legal-consent never runs this field through its sanitizer.
            //
            // Asked only when the block that would show it renders, so a wording source that logs
            // a fallback warning logs none on an authenticated reporter's render, which is right
            // for a guest-only checkbox. Written on one line deliberately: a `: null,` on a line of
            // its own compiles to no opcode, so a coverage driver never records it while PHPUnit
            // counts it as executable.
            'privacyNoticeWording' => $privacyAsked ? $privacy->wording()?->text : null,
            // Max message length for the live counter. Code points here match the
            // server's mb_strlen-based validation, so the two never disagree.
            'messageMax' => $this->messageMaxLengthHere(),
            // The four texts the views print, in this widget's words where it has them.
            'widgetTexts' => [
                'heading' => WidgetTexts::line($this->texts, 'heading'),
                'submit' => WidgetTexts::line($this->texts, 'submit'),
                'success' => WidgetTexts::line($this->texts, 'success'),
                'category' => WidgetTexts::line($this->texts, 'category'),
            ],
            // FAB corner for the built-in modal trigger. Passed through as configured, because the
            // fab component resolves it and a copy published before the logical corners only knows
            // the physical spellings. The fallback is spelled physically for that copy's sake; it
            // is the same corner as `bottom-end`.
            'fabPosition' => is_string($pos = config('visual-feedback.ui.position')) ? $pos : 'bottom-right',
            // The built-in FAB renders only for a modal widget whose trigger is `fab`.
            // With `none`/`inline` the host places its own <x-visual-feedback::trigger>
            // or <x-visual-feedback::fab>, keeping exactly one trigger per instance.
            'showFab' => $this->mode === 'modal' && config('visual-feedback.ui.trigger') === 'fab',
            // App locale for the client counter's Intl.NumberFormat — never a hardcoded
            // literal, so the thousands separator follows the reporter's language. Laravel names
            // a regional locale with an underscore (`pt_BR`), and Intl reads only the BCP 47 form
            // (`pt-BR`): handed `pt_BR`, it throws a RangeError and the counter stops.
            'appLocale' => str_replace('_', '-', app()->getLocale()),
            // The file picker's `accept` attribute, derived from the same server MIME
            // allowlist the validation uses — so the two can never drift apart.
            'acceptAttribute' => app(AttachmentPolicy::class)->acceptAttribute(),
            'screenshotEnabled' => $this->screenshotEnabled(),
            // Client-capture options. The shipped views render them onto the capture element,
            // where the component reads its own settings rather than the first config element
            // on the page; a view published before 0.10.0 passes them as `@js(...)` in x-data.
            'screenshotCaptureConfig' => ClientConfig::screenshot(),
        ]);
    }

    /**
     * The configured categories mapped to their labels, for the category picker.
     *
     * @return array<string, string>
     */
    private function categoryOptions(): array
    {
        $labels = app(CategoryLabels::class);

        $keys = $this->availableCategories !== []
            ? $this->availableCategories
            : (is_array($configured = config('visual-feedback.categories')) ? $configured : []);

        $options = [];

        foreach ($keys as $key) {
            if (is_string($key)) {
                $options[$key] = $labels->label($key);
            }
        }

        return $options;
    }

    /**
     * Rebuild the sealed instance-context prop into value objects. Only well-formed
     * entries (string key/label/value) survive; the host owns what it puts in the prop.
     *
     * @return list<ReportContextEntry>
     */
    private function instanceContext(): array
    {
        $entries = [];

        foreach ($this->context as $entry) {
            $key = $entry['key'] ?? null;
            $label = $entry['label'] ?? null;
            $value = $entry['value'] ?? null;

            if (is_string($key) && is_string($label) && is_string($value)) {
                $url = $entry['url'] ?? null;
                $identifier = $entry['identifier'] ?? null;

                $entries[] = new ReportContextEntry(
                    $key,
                    $label,
                    $value,
                    is_string($url) ? $url : null,
                    is_string($identifier) ? $identifier : null,
                );
            }
        }

        return $entries;
    }

    /**
     * How this widget wants one field: `off`, `optional` or `required`.
     *
     * The per-instance `fields` prop wins over configuration, because a docs page and a billing
     * page in the same application legitimately want different forms. It accepts the mode by
     * name, and it still accepts the boolean the prop was documented with — `['subject' => false]`
     * has been in consumers' templates since 0.1.0 and keeps meaning what it always meant.
     */
    private function fieldMode(string $field): string
    {
        $override = $this->fields[$field] ?? null;

        if (is_string($override) && in_array($mode = strtolower(trim($override)), Settings::FIELD_MODES, true)) {
            return $mode;
        }

        if (is_bool($override)) {
            return $override ? Settings::FIELD_OPTIONAL : Settings::FIELD_OFF;
        }

        return $this->settings()->fieldMode($field);
    }

    /**
     * Whether a field is enabled: a per-instance override wins over the config default.
     */
    private function fieldEnabled(string $field): bool
    {
        return $this->fieldMode($field) !== Settings::FIELD_OFF;
    }

    /**
     * Whether this widget shows a signed-in reporter the identity fields as well, as a contact form
     * does: `fields: ['signed_in' => true]`. The prop is sealed with the others, so a client cannot
     * turn it on.
     */
    private function identityOfSignedIn(): bool
    {
        return ($this->fields['signed_in'] ?? null) === true;
    }
}
