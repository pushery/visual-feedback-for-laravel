<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback;

use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Override;
use Psr\Log\LoggerInterface;
use Pushery\VisualFeedback\Abuse\AbuseGateManager;
use Pushery\VisualFeedback\Abuse\AbuseGateRegistry;
use Pushery\VisualFeedback\Abuse\BuiltinAbuseGate;
use Pushery\VisualFeedback\Abuse\TurnstileAbuseGate;
use Pushery\VisualFeedback\Channels\AttachmentRefcount;
use Pushery\VisualFeedback\Channels\ChannelRegistry;
use Pushery\VisualFeedback\Channels\DatabaseChannel;
use Pushery\VisualFeedback\Channels\MailChannel;
use Pushery\VisualFeedback\Channels\ReceiptStore;
use Pushery\VisualFeedback\Channels\TerminalSettleGate;
use Pushery\VisualFeedback\Channels\WebhookChannel;
use Pushery\VisualFeedback\Console\ForgetReporter;
use Pushery\VisualFeedback\Console\PruneReports;
use Pushery\VisualFeedback\Console\SweepOrphanAttachments;
use Pushery\VisualFeedback\Context\ContextRegistry;
use Pushery\VisualFeedback\Contracts\AbuseGate;
use Pushery\VisualFeedback\Contracts\ReportChannel;
use Pushery\VisualFeedback\Contracts\ResolvesReporter;
use Pushery\VisualFeedback\Events\ReportSubmitted;
use Pushery\VisualFeedback\Listeners\TrackReportSubmission;
use Pushery\VisualFeedback\Livewire\ReportBrowser;
use Pushery\VisualFeedback\Livewire\ReportWidget;
use Pushery\VisualFeedback\Privacy\ErasedReporters;
use Pushery\VisualFeedback\Reporter\GuardReporterResolver;
use Pushery\VisualFeedback\Support\CategoryLabels;
use Pushery\VisualFeedback\Support\ConfiguredLocale;
use Pushery\VisualFeedback\Support\LanguageFallbackLoader;
use Pushery\VisualFeedback\Support\PruneExpiredCacheKeys;
use Pushery\VisualFeedback\Support\PublishedBundle;
use Pushery\VisualFeedback\Support\RetentionSchedule;
use Pushery\VisualFeedback\Support\ScriptBundles;
use Pushery\VisualFeedback\Support\ScriptController;
use Pushery\VisualFeedback\Support\Settings;
use Pushery\VisualFeedback\Support\Stylesheet;
use Pushery\VisualFeedback\Support\StylesheetController;
use Pushery\VisualFeedback\Support\StylesheetPresence;

final class VisualFeedbackServiceProvider extends ServiceProvider
{
    /**
     * The sections of the config that are catalogs, as dotted paths from the config key: maps whose
     * keys the host chooses, one entry per plan, per document or per signing key. A key that a
     * published catalog leaves out was removed by the host rather than added by a later release, so
     * the merge takes a published catalog as it stands. A catalog the host never published arrives
     * whole from the default. A package lists such a section here, for example
     * 'visual-feedback.plans'.
     *
     * @var list<string>
     */
    private const array CATALOG_SECTIONS = [];

    /**
     * The oldest WireKit release the WireKit tree is served against.
     *
     * 2.70 is the oldest release this version supports, the one whose modal scrolls in its body
     * alone, so the report dialog shows one scrollbar in a short window. 2.66 is the release whose soft
     * buttons take the shade of the surface they stand on, so the tree's soft buttons read as
     * buttons in the report dialog and in a hovered row of the report browser. 2.64 is the release
     * whose labeled fields render a help text beside the label, which every field of the WireKit
     * form carries. 2.51 made the pager turn pages inside a Livewire component, which the report
     * browser's list uses. 2.50 made the modal panel a column, so the report dialog keeps its
     * header and its close button in reach when it is taller than the screen; from 2.49 the kit
     * also sets its floating trigger the same distance from both edges. Below the floor, `auto`
     * serves the plain tree rather than a tree that shows these defects or was never checked
     * against the installed release.
     */
    public const string WIREKIT_MINIMUM = '2.70.0';

    /**
     * Whether an installed WireKit is new enough for the tree this package ships.
     *
     * Split from the check itself so a test can drive the comparison without installing four
     * versions of a package. A null version means "not installed", which is a no.
     */
    public static function wireKitVersionSatisfies(?string $version): bool
    {
        if (! is_string($version)) {
            return false;
        }

        // A branch install is the newest state of the kit, not an old one. `dev-develop` carries no
        // number a floor could compare, and version_compare read it as older than every release,
        // so a host on WireKit's development branch was served the plain tree without a word. The
        // floor exists to keep templates that name missing components away from an old WireKit,
        // and a branch head is the install where those components are most certainly present.
        if (str_starts_with($version, 'dev-')) {
            return true;
        }

        // A branch alias (`2.x-dev`, `2.40.x-dev`) names a development line. Its open component is
        // read as the top of that line, so the alias satisfies the floor exactly when a release on
        // that line could.
        if (str_ends_with($version, '-dev')) {
            $version = str_replace('x', '99999', substr($version, 0, -4));
        }

        // The leading `v` has to go, and it is not cosmetic. Composer's getPrettyVersion returns
        // the tag as written — `v2.54.0` for this package's own vendor — and version_compare
        // reads a leading letter as a pre-release marker, so a `v`-tag compares below the bare
        // minimum. Left in place, the check says no while WireKit is installed, and every host
        // that has WireKit would be served the plain tree.
        return version_compare(ltrim($version, 'vV'), self::WIREKIT_MINIMUM, '>=');
    }

    /**
     * The view paths, in resolution order, for the tree the settings select.
     *
     * A named method rather than an inline ternary so the order can be asserted directly. It has
     * to be asserted directly, because asserting it through a second boot() does not work:
     * Laravel's loadViewsFrom appends to a namespace's hints rather than replacing them, so a
     * test that boots twice reads the paths of the first boot with the second appended — and
     * reports the wrong tree for the right reason.
     *
     * @return list<string>
     */
    public static function viewPaths(Settings $settings): array
    {
        $plain = __DIR__.'/../resources/views';

        // WireKit first when it is served: the finder walks these in turn, so a view that exists
        // in both trees resolves to the WireKit one while everything that exists only in the
        // plain tree keeps working untouched.
        return $settings->servesWireKitViews()
            ? [$plain.'/wirekit', $plain]
            : [$plain];
    }

    /**
     * Whether a package is installed at a version this package's WireKit tree can use.
     *
     * Takes the package name rather than hardcoding it, so the not-installed branch answers for
     * any package: with the name fixed, every branch below would be decided by the vendor tree
     * the code runs in, where WireKit is always present. A name that is absent reaches the guard
     * clause.
     *
     * The `class_exists` check that used to sit here is gone rather than hidden: this package is
     * installed by Composer, so Composer's own runtime class is present by construction. It was
     * a guard against a state that cannot occur, and it read as caution while being dead weight.
     */
    public static function packageSatisfiesWireKitFloor(string $package): bool
    {
        if (! InstalledVersions::isInstalled($package)) {
            return false;
        }

        return self::wireKitVersionSatisfies(InstalledVersions::getPrettyVersion($package));
    }

    /** Whether WireKit is installed at a version this package's WireKit tree can use. */
    public static function wireKitIsUsable(): bool
    {
        return self::packageSatisfiesWireKitFloor('pushery/wirekit');
    }

    #[Override]
    public function register(): void
    {
        // A regional locale reads this package's catalog of its language, `pt-BR` from `pt`, in this
        // package's namespace only. Registered here so it wraps the loader before the translator is
        // built from it.
        $this->app->extend('translation.loader', static fn (Loader $loader): Loader => new LanguageFallbackLoader($loader, 'visual-feedback'));

        $published = $this->app->make(ConfigRepository::class)->get('visual-feedback');
        $this->mergeConfigRecursivelyFrom(__DIR__.'/../config/visual-feedback.php', 'visual-feedback');
        $this->honorTheOlderFieldKeys(is_array($published) ? $published : []);

        $this->app->singleton(Settings::class);
        // Read now, before a request or a job can move it: App::setLocale() rewrites `app.locale`.
        $this->app->instance(ConfiguredLocale::class, ConfiguredLocale::from($this->app->make(ConfigRepository::class)->get('app.locale')));
        // Scoped, so the memoized measurement happens once per request or queued job: two
        // <x-visual-feedback::scripts /> tags on one page would otherwise hash the same two files
        // twice, and a long-running worker would keep the answer from before a re-publish.
        $this->app->scoped(PublishedBundle::class);
        // Scoped for the same lifecycle, and one more reason: it is an observation about the
        // document being rendered. The stylesheet partial writes it, the scripts tag reads it,
        // and they are two templates that never see each other. The class says why a plain
        // singleton would carry one document's answer into the next.
        $this->app->scoped(StylesheetPresence::class);
        $this->app->singleton(CategoryLabels::class);
        $this->app->singleton(ContextRegistry::class);
        $this->app->bind(ResolvesReporter::class, GuardReporterResolver::class);

        // The abuse gate is the composite: the builtin floor always runs, with additional
        // drivers (botgate) layered on top when available — so a provider outage
        // or a botgate-less install can never remove the floor.
        // The registry is a singleton: a host registers its driver once, at boot, and every
        // resolution of the gate must see that registration. It starts with the driver this
        // package ships, `turnstile`; a host that registers a gate under the same name replaces it,
        // because a registration overwrites by name.
        $this->app->singleton(AbuseGateRegistry::class, static function (Application $app): AbuseGateRegistry {
            $registry = new AbuseGateRegistry($app->make(Settings::class), $app->make(LoggerInterface::class));
            $registry->register('turnstile', static fn (): AbuseGate => $app->make(TurnstileAbuseGate::class));

            return $registry;
        });

        $this->app->bind(AbuseGate::class, fn (Application $app): AbuseGate => new AbuseGateManager(
            $app->make(BuiltinAbuseGate::class),
            // The configured driver's gate, or none — the floor above runs either way. This used
            // to be a hard-coded `[]`, which made `abuse.driver` a documented setting that
            // selected nothing.
            $app->make(AbuseGateRegistry::class)->additional(),
            $app->make(LoggerInterface::class),
            // Read at check time, not here: `abuse.drivers.<name>.on_error` is a per-request
            // question, and a host that binds this gate once at boot must still be able to flip
            // the mode in a config cache warmed afterwards.
            $app->make(Settings::class),
        ));

        // The delivery-channel registry + its public manager (the VisualFeedback facade target).
        // The built-in channels register their own factories in boot(); custom channels register
        // via VisualFeedback::extend(). Singletons, so a host's extend() at boot holds for every
        // request after it.
        $this->app->singleton(ChannelRegistry::class);
        $this->app->singleton(VisualFeedback::class);
        // Cache-backed per-report delivery receipts — present even for a mail-only, DB-less consumer.
        $this->app->singleton(ReceiptStore::class);
    }

    public function boot(): void
    {
        // The bookkeeping of a delivery and the erasure records live on the store `cache.state_store`
        // names, or on the default store while it names none, and the pruner reaches that store too.
        // The key is read when a class is built, and bound first, before anything below builds one.
        $this->app->when([ReceiptStore::class, TerminalSettleGate::class, AttachmentRefcount::class, ErasedReporters::class])
            ->needs(CacheRepository::class)
            ->give(static fn (Application $app): CacheRepository => $app->make(CacheFactory::class)->store($app->make(Settings::class)->stateStore()));
        $this->app->when(PruneExpiredCacheKeys::class)
            ->needs('$also')
            ->give(static fn (Application $app): array => [['store' => $app->make(Settings::class)->stateStore(), 'keys' => ['visual-feedback:']]]);

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'visual-feedback');
        // A list, and the order is the whole mechanism: Laravel resolves a namespaced view
        // against these paths in turn, so putting the WireKit directory first makes every view
        // that exists in both trees resolve to the WireKit one, while everything that exists in
        // only the plain tree keeps working untouched.
        //
        // Done here rather than by choosing a view name in render(), and that is not a style
        // preference: the anonymous components <x-visual-feedback::fab> and ::trigger never go
        // through render(), so a name-based choice would serve a WireKit panel behind a plain
        // trigger. A path list covers every resolution in the package at once.
        //
        // A host's published copy in resources/views/vendor still wins over both — Laravel puts
        // it ahead of any package path — so publishing remains the way to actually edit the
        // templates, and this key is the way to choose between them without maintaining a copy.
        //
        // A Settings of its own rather than the container's singleton, so the boot resolves nothing
        // of the package's that a request would then inherit.
        $this->loadViewsFrom(self::viewPaths(new Settings), 'visual-feedback');

        // The two routes the package registers by itself. The first serves the stylesheet
        // `@include('visual-feedback::style')` links: a host's layout names the sheet with that include and nothing
        // else, so the file it links has to be served without a route the host writes. The second serves the
        // scripts where `ui.scripts` is `route`, under a digest of their bytes, so a server on another release
        // cannot answer for them. Both run outside the `web` group, so an answer sets no cookie and a shared cache
        // may keep it; the digest in the address is what lets it be kept.
        if (! $this->app instanceof CachesRoutes || ! $this->app->routesAreCached()) {
            Route::get('visual-feedback/stylesheet/{version}.css', StylesheetController::class)
                ->where('version', '[0-9a-f]{16}')
                ->name(Stylesheet::ROUTE);
            Route::get('visual-feedback/script/{version}/{file}', ScriptController::class)
                ->where('version', '[0-9a-f]{16}')
                ->whereIn('file', ScriptBundles::FILES)
                ->name(ScriptBundles::ROUTE);
        }

        Livewire::component('visual-feedback.report-widget', ReportWidget::class);

        // The browser is registered but not routed. Registration makes it usable from a host's
        // own Blade; reaching it needs a route the host writes, and reaching its data needs a
        // gate the host defines. Both are deliberate: this package ships an optional reader,
        // not an admin panel it opens by itself.
        Livewire::component('visual-feedback.report-browser', ReportBrowser::class);

        // The optional Matomo bridge — a no-op without the package (the listener's bridge guards it).
        Event::listen(ReportSubmitted::class, TrackReportSubmission::class);

        // The built-in delivery channels, as lazy factories. Each is instantiated only when its
        // config key is enabled + available (ChannelRegistry), so an unused channel costs nothing
        // (a disabled channel's factory never runs; an enabled-but-unavailable one, with no mail
        // recipient, no reports table or no webhook target, is dropped).
        //
        // Registered when the registry is first resolved, at a submit or at a host's extend(),
        // rather than by resolving it here: nothing of the delivery graph is built on a boot that
        // delivers nothing. Each factory builds its channel in the container of the request it
        // delivers for, so the channel reads that request's configuration.
        $this->callAfterResolving(ChannelRegistry::class, static function (ChannelRegistry $registry): void {
            $registry->register('mail', static fn (): ReportChannel => app(MailChannel::class));
            $registry->register('database', static fn (): ReportChannel => app(DatabaseChannel::class));
            $registry->register('webhook', static fn (): ReportChannel => app(WebhookChannel::class));
        });

        if ($this->app->runningInConsole()) {
            $this->registerPublishing();
            $this->commands([PruneReports::class, ForgetReporter::class, SweepOrphanAttachments::class]);

            // `php artisan about` carries the state of the published bundle and of the two
            // retention commands. Forgetting to republish after an upgrade, and leaving those
            // commands out of the scheduler, are the failures this setup produces with no other
            // signal: the old copy keeps working and is the previous release, and reports and
            // files nobody prunes pile up. The closure defers the measurement to the moment
            // somebody asks, and the console guard keeps it off every web request entirely.
            AboutCommand::add('Visual Feedback', fn (): array => [
                'Published bundle' => $this->app->make(PublishedBundle::class)->label(),
                'Report prune' => $this->app->make(RetentionSchedule::class)->prune(),
                'Orphan sweep' => $this->app->make(RetentionSchedule::class)->sweep(),
            ]);
        }
    }

    private function registerPublishing(): void
    {
        // Publish targets resolve through the Application contract's path methods, which are
        // equivalent to the config_path()/lang_path() helpers. Each group also carries the bare
        // 'visual-feedback' umbrella tag, so `vendor:publish --tag="visual-feedback"`
        // publishes every resource at once — the convention the official skeleton sets.
        $this->publishes([
            __DIR__.'/../config/visual-feedback.php' => $this->app->configPath('visual-feedback.php'),
        ], ['visual-feedback', 'visual-feedback-config']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/visual-feedback'),
        ], ['visual-feedback', 'visual-feedback-lang']);

        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/visual-feedback'),
        ], ['visual-feedback', 'visual-feedback-views']);

        // The compiled JS bundle, published to the Application contract's publicPath(). Rides
        // the umbrella tag — the assets are part of the normal install.
        $this->publishes([
            __DIR__.'/../dist' => $this->app->publicPath('vendor/visual-feedback'),
        ], ['visual-feedback', 'visual-feedback-assets']);

        // WireKit-native view variants. Publishing this tag overwrites the plain stubs with
        // the token-based versions (built from real <x-wirekit::*> components), so it is
        // deliberately not part of the umbrella tag — publishing both at once contradicts
        // itself. The shared form partial keeps its wirekit/ path so the override's @include
        // still resolves to it.
        $this->publishes([
            __DIR__.'/../resources/views/wirekit/livewire/report-widget.blade.php' => $this->app->resourcePath('views/vendor/visual-feedback/livewire/report-widget.blade.php'),
            __DIR__.'/../resources/views/wirekit/livewire/_report-form.blade.php' => $this->app->resourcePath('views/vendor/visual-feedback/wirekit/livewire/_report-form.blade.php'),
            __DIR__.'/../resources/views/wirekit/components/fab.blade.php' => $this->app->resourcePath('views/vendor/visual-feedback/components/fab.blade.php'),
            __DIR__.'/../resources/views/wirekit/components/trigger.blade.php' => $this->app->resourcePath('views/vendor/visual-feedback/components/trigger.blade.php'),
            __DIR__.'/../resources/views/wirekit/components/standalone.blade.php' => $this->app->resourcePath('views/vendor/visual-feedback/components/standalone.blade.php'),
        ], 'visual-feedback-wirekit');

        // The optional DatabaseChannel migrations. Deliberately not in the umbrella (like wirekit):
        // a standard install must not get the table — only a consumer who publishes this tag and
        // migrates opts in. Their 0001_… prefixes keep them first, before the host's own
        // migrations, and in the order they have to run: the table, the indexes added to it, then the
        // fold of the addresses stored before the channel stored them in lower case.
        $this->publishes([
            __DIR__.'/../database/migrations/optional/0001_01_01_000000_create_visual_feedback_reports_table.php' => $this->app->databasePath('migrations/0001_01_01_000000_create_visual_feedback_reports_table.php'),
            __DIR__.'/../database/migrations/optional/0001_01_01_000001_add_reporter_id_index_to_visual_feedback_reports_table.php' => $this->app->databasePath('migrations/0001_01_01_000001_add_reporter_id_index_to_visual_feedback_reports_table.php'),
            __DIR__.'/../database/migrations/optional/0001_01_01_000002_add_category_index_to_visual_feedback_reports_table.php' => $this->app->databasePath('migrations/0001_01_01_000002_add_category_index_to_visual_feedback_reports_table.php'),
            __DIR__.'/../database/migrations/optional/0001_01_01_000003_add_mode_index_to_visual_feedback_reports_table.php' => $this->app->databasePath('migrations/0001_01_01_000003_add_mode_index_to_visual_feedback_reports_table.php'),
            __DIR__.'/../database/migrations/optional/0001_01_01_000004_fold_reporter_emails_in_visual_feedback_reports_table.php' => $this->app->databasePath('migrations/0001_01_01_000004_fold_reporter_emails_in_visual_feedback_reports_table.php'),
        ], 'visual-feedback-migrations');
    }

    /**
     * Merge the shipped config under a published one, descending into maps.
     *
     * Laravel's `mergeConfigFrom()` is a flat `array_merge`, so it asks one question per top-level
     * key: is it already there? A host that ran `vendor:publish` has every top-level key, so a key
     * this package adds inside one of those blocks in a later release never reaches them. Their
     * block wins whole, the new setting reads as null, and nothing errors or logs.
     *
     * Recursing is not enough on its own, and this is the half that gets skipped — a list is a value, never a structure. The trap next
     * door is `array_replace_recursive()`, which the framework's own `replaceConfigRecursivelyFrom()`
     * uses: it merges lists by index. A host narrowing this package's shipped `attachments.mimes`
     * to a shorter set would get the removed types back, and an upload allowlist that regains
     * entries the host removed is a security regression rather than a merge. So recursion stops
     * at any list on either side, and what the host wrote stands.
     *
     * `array_is_list([])` is true, which is the behavior you want: an empty array is a host saying
     * "none", and descending into it could only re-introduce what it emptied.
     *
     * Note the early return, and what it does not mean. A cached config was merged when it was
     * cached: `config:cache` builds the configuration in a fresh application, where this method
     * runs, and caches the result, so the return only skips merging again on every request. What a
     * cached install can lack is a key added by an upgrade made after it was cached, until
     * `config:cache` runs again, which is why a read site for a nested key still needs a fallback
     * that agrees with the shipped default.
     *
     * Recursion stops at a catalog as well, a section named in CATALOG_SECTIONS. Its keys are the
     * host's, so a key missing from the published catalog is one the host removed, and laying the
     * default under it would hand that entry back.
     *
     * Adopted from the package skeleton rather than invented here, so the packages that had solved
     * this apiece stop each carrying their own answer.
     */
    private function mergeConfigRecursivelyFrom(string $path, string $key): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $shipped = require $path;

        $repository = $this->app->make(ConfigRepository::class);
        $existing = $repository->get($key);

        // Neither side is provably string-keyed: a config array is just an array. The recursion
        // below is written for that -- it asks whether a value is a list, never whether a key is
        // a string.
        $repository->set($key, $this->mergeConfigSections(
            is_array($shipped) ? $shipped : [],
            is_array($existing) ? $existing : [],
            $key.'.',
            self::CATALOG_SECTIONS,
        ));
    }

    /**
     * Let a field described in the older keys keep the behavior its file gives it.
     *
     * A config file published before 0.9.0 says how a field behaves through
     * `fields.<f>.enabled` and `guests.require_<f>`, and carries no `fields.<f>.mode`. The section
     * merge fills that `mode` from the shipped file, and Settings::fieldMode() takes `mode` first,
     * so the shipped default would overrule what the file says: a switched-off subject back on
     * the form, required name and email optional. For a field the published file describes in the
     * older keys only, the merged `mode` is cleared and those keys answer, as they did before the
     * merge reached nested keys.
     *
     * @param  array<array-key, mixed>  $published
     */
    private function honorTheOlderFieldKeys(array $published): void
    {
        $fields = is_array($published['fields'] ?? null) ? $published['fields'] : [];
        $guests = is_array($published['guests'] ?? null) ? $published['guests'] : [];
        $config = $this->app->make(ConfigRepository::class);

        foreach (['subject', 'name', 'email', 'phone'] as $field) {
            $block = is_array($fields[$field] ?? null) ? $fields[$field] : [];

            if (array_key_exists('mode', $block)) {
                continue;
            }

            if (array_key_exists('enabled', $block) || array_key_exists("require_{$field}", $guests)) {
                $config->set("visual-feedback.fields.{$field}.mode");
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $shipped
     * @param  array<array-key, mixed>  $published
     * @param  string  $path  the dotted path of the two maps, so a catalog is recognized at any depth
     * @param  list<string>  $catalogs  the dotted paths of the catalogs, which the merge takes as published
     * @return array<array-key, mixed>
     */
    private function mergeConfigSections(array $shipped, array $published, string $path = '', array $catalogs = []): array
    {
        foreach ($shipped as $key => $value) {
            if (! array_key_exists($key, $published)) {
                $published[$key] = $value;

                continue;
            }

            // Recurse only where both sides are maps and the section is no catalog. If either is a
            // list, or the published value is a scalar or an explicit null, what the host wrote stands.
            if (is_array($value) && is_array($published[$key]) && ! array_is_list($value) && ! array_is_list($published[$key]) && ! in_array($path.$key, $catalogs, true)) {
                $published[$key] = $this->mergeConfigSections($value, $published[$key], $path.$key.'.', $catalogs);
            }
        }

        return $published;
    }
}
