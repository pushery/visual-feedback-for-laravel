<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Livewire;

use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Pushery\VisualFeedback\Attachments\EmptyDirectoryPruner;
use Pushery\VisualFeedback\Console\Concerns\ResolvesReportStorage;
use Pushery\VisualFeedback\Livewire\Concerns\RestoresNulledProperties;
use Pushery\VisualFeedback\Support\CategoryLabels;
use Pushery\VisualFeedback\Support\ClientConfig;
use Pushery\VisualFeedback\Support\TableLookup;

/**
 * A minimal browser over the reports table — deliberately minimal, and deliberately optional.
 *
 * The package's stated position is "bring your own admin": the table is public API and a host
 * that wants a rich console builds one. This exists for the host that wants to read its
 * feedback without building anything, and it covers what such a host actually needs — filter,
 * detail with the screenshot, and delete with the files cleaned up — rather than a subset that
 * sends them off to write the rest themselves.
 *
 * Three things make it safe to ship at all, and each is a decision rather than a default:
 *
 * 1. It is unreachable until a host routes it. The package registers the component but no
 *    route. Livewire components are addressable by name over the update endpoint, which is why
 *    the authorization below is not a formality — see `livewire-audit`, and this repository's
 *    own audit lineage: a component reachable by name is a component that must check.
 *
 * 2. Authorization is fail-closed and re-checked per action. The gate name is the package's;
 *    its definition is the host's, and this package deliberately does not define it. An
 *    undefined gate denies in Laravel, so a host that installs the package and does nothing
 *    else has an endpoint that answers 403 — not one that answers with its users' feedback.
 *
 *    Per action, not once in mount(): a Livewire component re-hydrates on every request from
 *    client-supplied state, so a check that ran only at mount is a check that ran on a request
 *    nobody is making any more.
 *
 *    And per public method, not per render: a client can call any public method of a component
 *    by name and mark the call renderless, which skips render() and the check in it while the
 *    method's return value still travels back. So every public method checks, and the helpers
 *    the view needs are private, out of the client's reach. render() hands their results to the
 *    view, and a published view that still calls them keeps working, because Livewire renders
 *    a component's view bound to the component.
 *
 * 3. The table is optional, so this is too. Without the opt-in migration there is nothing to
 *    browse, and the component says so instead of throwing — the same shape DatabaseChannel
 *    already uses for the same condition.
 */
final class ReportBrowser extends Component
{
    use ResolvesReportStorage;
    use RestoresNulledProperties;
    use WithPagination;

    /**
     * The gate a host defines to open this view.
     *
     * A constant rather than a config key on purpose: a name that can be changed in
     * configuration is a name an attacker's environment can change too, and there is no reason
     * a host needs two ways to spell it. What is configurable is whether the host defines the
     * gate at all.
     */
    public const string GATE = 'viewVisualFeedbackReports';

    /** The filters. `#[Url]` so a filtered view is a shareable link rather than lost on reload. */
    #[Url(as: 'mode', keep: false)]
    public string $filterMode = '';

    #[Url(as: 'category', keep: false)]
    public string $filterCategory = '';

    #[Url(as: 'from', keep: false)]
    public string $filterFrom = '';

    #[Url(as: 'to', keep: false)]
    public string $filterTo = '';

    /** The report open in the detail pane, by uuid. Empty means the list. */
    public string $selected = '';

    /** Whether the last delete kept its report because the disk would not delete the files. */
    public bool $deleteFailed = false;

    /** The answer tableExists() gave in this request, kept for the rest of it. */
    private ?bool $reportsTableExists = null;

    /** Whether this request deleted a report, so the page puts the focus on the line that says so. */
    private bool $justDeleted = false;

    /**
     * The level of the browser's title: 1 for a page that shows the browser alone, 2 to 5 for a host
     * page with a title of its own, 0 for no title at all. Its sections, the empty states and an open
     * report, stand one level below, or at 2 without a title.
     *
     * Clamped rather than locked, as the widget's props are: it decides the page's headings and
     * nothing else, a lock would throw on a write where a clamp keeps the page, and a value a request
     * writes is held to the same range the mount is.
     */
    public int $headingLevel = 1;

    public function mount(int $headingLevel = 1): void
    {
        $this->authorizeBrowsing();
        $this->headingLevel = $this->aHeadingLevel($headingLevel);
    }

    /** The clamp of {@see mount()} on a value a request writes. */
    public function updatedHeadingLevel(): void
    {
        $this->headingLevel = $this->aHeadingLevel($this->headingLevel);
    }

    /** A title level the views render: 0 to 5, and 1 for anything else. */
    private function aHeadingLevel(int $level): int
    {
        return $level >= 0 && $level <= 5 ? $level : 1;
    }

    /**
     * The one authorization point, called by every entry.
     *
     * `Gate::allows` rather than `Gate::authorize` so the denial is this method's to shape: a
     * 403 for a page a host has not opened is the right answer, and it must be the same answer
     * whether the gate is undefined or defined-and-denying. A host must not be able to tell
     * "no such feature here" from "not for you" by the status code.
     */
    private function authorizeBrowsing(): void
    {
        abort_unless(Gate::allows(self::GATE), 403);
    }

    /**
     * Reset to the first page whenever a filter moves, or page 4 of the old result set shows nothing. A
     * filter written as `null` first gets its default back (see {@see RestoresNulledProperties}).
     */
    public function updated(string $property): void
    {
        $this->restoreANulledProperty($property);

        if (str_starts_with($property, 'filter')) {
            $this->resetPage();
        }
    }

    public function open(string $uuid): void
    {
        $this->authorizeBrowsing();

        $this->selected = $uuid;
    }

    public function close(): void
    {
        $this->authorizeBrowsing();

        $this->selected = '';
    }

    /** Whether any filter of the list is set. */
    private function filtered(): bool
    {
        return $this->filterMode !== '' || $this->filterCategory !== '' || $this->filterFrom !== '' || $this->filterTo !== '';
    }

    public function clearFilters(): void
    {
        $this->authorizeBrowsing();

        $this->filterMode = '';
        $this->filterCategory = '';
        $this->filterFrom = '';
        $this->filterTo = '';
        $this->resetPage();
    }

    /**
     * Delete one report and its attachment files.
     *
     * Files first, then the row — the same order `visual-feedback:prune` uses, and for the same
     * reason: a row deleted first leaves paths nobody can resolve any more, and the files leak
     * for the lifetime of the disk. The orphan sweep is a backstop for eviction, not a license
     * to delete in the convenient order.
     *
     * The uuid arrives from the client, so it is authorized and then used only as a WHERE
     * value. Nothing here trusts a client-supplied path. A value that is no uuid names no
     * report and is not looked up at all: PostgreSQL refuses to compare it with its `uuid`
     * column rather than finding nothing.
     */
    public function delete(string $uuid): void
    {
        $this->authorizeBrowsing();

        if (! Str::isUuid($uuid)) {
            return;
        }

        $config = app(Config::class);
        $db = app(DatabaseManager::class);
        $table = $this->reportsTable($config);

        if (! $this->tableExists()) {
            return;
        }

        $row = $db->connection()->table($table)->where('uuid', $uuid)->first();

        if ($row === null) {
            return;
        }

        $paths = $this->attachmentPaths($row->attachments ?? null);
        $disk = app(FilesystemFactory::class)->disk($this->attachmentsDisk($config));

        // A failed delete answers `false` on a disk that is not configured to throw. The row is
        // the only reference to those files, so it stays, and the page says so.
        $this->deleteFailed = $paths !== [] && ! $disk->delete($paths);

        if ($this->deleteFailed) {
            return;
        }

        // Every file sat in a directory of its own, and once the row is gone nothing names that
        // directory any more: removed here when empty, as prune and forget do, or it stays forever.
        app(EmptyDirectoryPruner::class)->prune($disk, $paths, $this->attachmentsDirectory($config));

        $db->connection()->table($table)->where('uuid', $uuid)->delete();

        if ($this->selected === $uuid) {
            $this->selected = '';
        }

        $this->resetPage();
        $this->justDeleted = true;
    }

    /**
     * Whether the opt-in table exists at all. The view branches on this rather than erroring.
     *
     * Asked once per request: a render reads it for the list, the detail pane, both filters and
     * the view, and every read was a query against the database catalog. Livewire builds the
     * component anew for each request, so a table migrated in between is seen on the next one.
     */
    private function tableExists(): bool
    {
        return $this->reportsTableExists ??= TableLookup::exists($this->reportsTable(app(Config::class)));
    }

    /**
     * The distinct categories present in the data, for the filter.
     *
     * Read from the rows rather than from configuration on purpose: a report keeps the category
     * it was filed under, so a category removed from config still exists in the table — and a
     * filter built from config alone could not reach those rows at all.
     *
     * @return list<string>
     */
    private function categories(): array
    {
        if (! $this->tableExists()) {
            return [];
        }

        /** @var list<string> $values */
        $values = app(DatabaseManager::class)->connection()
            ->table($this->reportsTable(app(Config::class)))
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();

        return $values;
    }

    /**
     * When a report arrived, as its reader writes a date and a time. The column holds the moment as the
     * application wrote it, in its own time zone, and a value that does not read as a moment is shown as
     * it is rather than as the moment the page was rendered.
     *
     * @param  mixed  $value  the created_at column as the driver returns it
     */
    private function receivedLabel(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $zone = config('app.timezone');

        try {
            return Date::parse($value, is_string($zone) && $zone !== '' ? $zone : 'UTC')
                ->settings(['locale' => app()->getLocale()])
                ->isoFormat('lll');
        } catch (InvalidArgumentException) {
            return $value;
        }
    }

    /** The words for a widget mode, `modal` or `inline`, and for a mode without a translation its own words. */
    private function modeLabel(string $mode): string
    {
        $key = 'visual-feedback::browser.modes.'.$mode;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($mode);
    }

    /**
     * The modes present in the data, same reasoning as categories().
     *
     * @return list<string>
     */
    private function modes(): array
    {
        if (! $this->tableExists()) {
            return [];
        }

        /** @var list<string> $values */
        $values = app(DatabaseManager::class)->connection()
            ->table($this->reportsTable(app(Config::class)))
            ->select('mode')
            ->distinct()
            ->orderBy('mode')
            ->pluck('mode')
            ->all();

        return $values;
    }

    /**
     * A displayable URL for one attachment, or null when there is none to give.
     *
     * Null is the common and correct answer: the attachments disk is private in every shipped
     * configuration, and a private disk has no public URL. This deliberately does not invent
     * one — no signed route, no streaming controller, no `storage:link` assumption. Adding any
     * of those would put a package-owned download endpoint in front of a host's private files,
     * which is a far larger decision than "let me look at my feedback" and is exactly the sort
     * of thing a host should build deliberately if they want it.
     *
     * So the detail pane shows the path when it cannot show the picture. That is honest and
     * still useful — it is what a host needs to fetch the file with their own tooling.
     */
    private function attachmentUrl(string $path): ?string
    {
        $config = app(Config::class);
        $disk = $this->attachmentsDisk($config);

        // The decider is the disk's configured `url`, not whether url() throws.
        // The first version of this method asked the adapter and treated a RuntimeException as
        // "no url". Measured: Laravel's local driver does not throw — it falls back to
        // `/storage/<path>`, which resolves only if the host ran `storage:link` and the file
        // lives under the public disk root. On the shipped private disk that URL is a 404, so
        // the browser would have rendered a broken image and called it a preview.
        //
        // Reading the configuration answers the question that actually matters: did the host
        // declare this disk publicly addressable. A disk with no `url` is private by the host's
        // own configuration, and the detail pane shows the path instead — which is honest and
        // is what they need to fetch the file with their own tooling.
        if (! is_string($config->get("filesystems.disks.{$disk}.url"))) {
            return null;
        }

        // No try/catch, and that is a decision. A `RuntimeException` here means the host
        // declared `url` on a disk whose adapter cannot produce one — a configuration error
        // that should be loud, not swallowed into a silently missing preview. The guard against
        // inventing a URL is the config check above, which decides both directions before this.
        $url = app(FilesystemFactory::class)->disk($disk)->url($path);

        return $url === '' ? null : $url;
    }

    /**
     * The attachment entries of one report, decoded.
     *
     * @param  mixed  $json  the attachments the column as the driver returns it: a JSON string, or null
     * @return list<string>
     */
    private function attachmentsOf(mixed $json): array
    {
        return $this->attachmentPaths($json);
    }

    /**
     * Whether a path looks like an image this browser can preview inline.
     *
     * Extension-based and deliberately narrow. The alternative — reading the file to sniff its
     * type — would mean the browser fetches every attachment of every listed report just to
     * decide how to render a link, and a report can carry several.
     */
    private function isPreviewable(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);
    }

    /**
     * The attachments of the open report as the detail pane shows them: each path, its URL when
     * the disk has one, and whether the picture can be shown inline.
     *
     * @param  mixed  $json  the attachments the column as the driver returns it: a JSON string, or null
     * @return list<array{path: string, url: ?string, previewable: bool}>
     */
    private function attachmentsShown(mixed $json): array
    {
        return array_map(fn (string $path): array => [
            'path' => $path,
            'url' => $this->attachmentUrl($path),
            'previewable' => $this->isPreviewable($path),
        ], $this->attachmentsOf($json));
    }

    /** The filtered query, shared by the list and by the detail lookup. */
    private function query(): Builder
    {
        $query = app(DatabaseManager::class)->connection()
            ->table($this->reportsTable(app(Config::class)));

        if ($this->filterMode !== '') {
            $query->where('mode', $this->filterMode);
        }

        if ($this->filterCategory !== '') {
            $query->where('category', $this->filterCategory);
        }

        // Whole days on both ends: a reader typing a date means the day, not midnight. Without
        // the end-of-day the `to` filter silently excludes everything filed after 00:00:00 on
        // the very day the reader asked for, which reads as "no reports today".
        $from = $this->day($this->filterFrom);
        $to = $this->day($this->filterTo);

        if ($from !== null) {
            $query->where('created_at', '>=', $from.' 00:00:00');
        }

        if ($to !== null) {
            $query->where('created_at', '<=', $to.' 23:59:59');
        }

        return $query;
    }

    /**
     * A bound of the period as the day it names, or null when it names none.
     *
     * The bounds arrive in the URL, so they are client input. A value that is not a `Y-m-d`
     * date bounds nothing: compared with a timestamp, PostgreSQL refuses it rather than
     * matching no row.
     */
    private function day(string $value): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    public function render(): View
    {
        $this->authorizeBrowsing();

        // The id breaks ties between reports filed in the same second. Without it the engine may
        // order such rows differently for each page, and a report then shows on two pages or none.
        $reports = $this->tableExists()
            ? $this->query()->orderByDesc('created_at')->orderByDesc('id')->paginate(20)
            : null;

        $detail = null;

        // `selected` is client state, and a value that is no uuid opens nothing, for the reason
        // delete() gives.
        if (Str::isUuid($this->selected) && $this->tableExists()) {
            $detail = app(DatabaseManager::class)->connection()
                ->table($this->reportsTable(app(Config::class)))
                ->where('uuid', $this->selected)
                ->first();
        }

        // The page's title for a host that routes the component as a full page
        // (`Route::livewire(...)`): Livewire hands it to the layout as `$title`. Embedded in a view
        // of the host's own, the component has no say over the document title, and this does nothing.
        $categories = $this->categories();
        $modes = $this->modes();

        return view('visual-feedback::livewire.report-browser', [
            // The level of the sections below the title, or of the first ones on a page without it.
            'sectionLevel' => max(1, $this->headingLevel) + 1,
            'tableExists' => $this->tableExists(),
            'reports' => $reports,
            'detail' => $detail,
            'attachments' => $detail === null ? [] : $this->attachmentsShown($detail->attachments ?? null),
            'categories' => $categories,
            'modes' => $modes,
            // Whether a filter is set: an empty list says whether the filters or the absence of any report empties
            // it, and the reset shows only while there is a filter to clear.
            'filtered' => $this->filtered(),
            // The words a person reads for each stored value: a category as the widget names it, a mode
            // as this browser names it. A value without a translation reads as its own words.
            'categoryLabels' => array_combine($categories, array_map(app(CategoryLabels::class)->label(...), $categories)),
            'modeLabels' => array_combine($modes, array_map($this->modeLabel(...), $modes)),
            // When a report arrived, as its reader writes a date and a time, for the list and the open report.
            'receivedLabel' => $this->receivedLabel(...),
            // The attribute the capture blanks, on what the browser shows of a reporter. The browser
            // renders on a page the widget appears on, and a report filed from it would carry the
            // name, the address and the message of other reporters in its screenshot.
            'redact' => new ComponentAttributeBag([ClientConfig::redactAttribute() => true]),
            // A delete removes the row that held the focus, and the browser then hands it to the
            // document body. The line that says the report is deleted takes it instead. It renders in
            // the request of the delete alone, so Alpine starts it once and moves the focus once.
            'justDeleted' => $this->justDeleted,
        ])->title(__('visual-feedback::browser.title'));
    }
}
