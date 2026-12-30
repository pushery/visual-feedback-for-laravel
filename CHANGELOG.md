# Changelog

All notable changes to `pushery/visual-feedback-for-laravel` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), with Fixed and Security ahead of Deprecated and Removed from 0.19.0 on, and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Every entry that changes what a consuming application has to do carries an **Upgrade** note. A release without one is a release you can take without reading.

## [0.41.0] - 2026-12-29

### 🐛 Fixed

- **`visual-feedback:forget` with `--guests-only` keeps the signed-in reports when code calls it.** A switch handed over from code can arrive as the text `1`, as in `Artisan::call('visual-feedback:forget', ['email' => $email, '--guests-only' => '1'])` or through `tenants:run` of `stancl/tenancy`. The command took the text for no switch and erased the signed-in reports under that address as well. It now reads `1`, `true`, `yes` and `on` as on, `0`, `false`, `no` and `off` as off, and refuses any other value before it erases anything. Nothing changes on the command line.

- **`visual-feedback:forget` finds a person's reports under both spellings of a domain such as `bücher.de`.** `anna@bücher.de` and `anna@xn--bcher-kva.de` are one mailbox. Chrome and Edge sent the second from the address field of the widget and of the standalone form and Firefox sent what was typed, and the command asked only for the address it was given, so the reports under the other spelling stayed, and a report still in the queue was stored and mailed after the erasure. The command and the record it keeps of an erasure now cover both, `straße.de` and `strasse.de` stay two domains, and the address field of both forms is a text field with the keyboard for an address, so a report carries the address as it was typed. `symfony/polyfill-intl-idn` is a new requirement, which `laravel/framework` already installs through `symfony/mime`.

  **Upgrade:** an application that has already erased an address with an umlaut or another non-ASCII letter in its domain runs `visual-feedback:forget` for it again after the update. A published copy of the views, the standalone form's included, keeps `type="email"` until its address field is changed to `type="text"` with `inputmode="email"`, `autocapitalize="none"`, `autocorrect="off"` and `spellcheck="false"`. A listener or webhook receiver that expects the domain of a reporter's address in ASCII now gets it as it was typed.

- **A mailer that Laravel sends through `log` or `array` because of its `url`, or because of a legacy `mail.driver`, no longer counts as one that delivers.** The deliverability check of the mail channel read `mail.mailers.<name>.transport` alone. Laravel takes the transport from the scheme of the mailer's `url` where it has one, and a `mail.driver` from an older `config/mail.php` before every other mail setting. So with `MAIL_URL=log://localhost` on an `smtp` mailer the channel took a report, the reporter was thanked, the receipt said `delivered`, and the mail stood in the log alone. The channel now skips itself there and says in the log which setting to change. The other way round, a mailer whose `url` names a transport that sends is no longer skipped for a `log` in its entry. A transport counts in every spelling Laravel reads, so `LOG` is `log`, and a `round-robin` mailer is read by the mailers it lists. The sender the channel checks before it takes a report comes from the same reading.

  **Upgrade:** nothing where mail leaves the application. Where it reaches `log` or `array` through a `url`, a `mail.driver` or a spelling such as `LOG`, the mail channel is idle from this version on, and a reporter whose report no other channel takes reads a failure instead of the thank-you. The cure is a mailer that sends, or `VISUAL_FEEDBACK_MAIL_REQUIRE_DELIVERABLE_TRANSPORT=false` where the log is meant to receive the reports.

### 🔒 Security

- **A guest address over its length is refused before the rules for its form read it.** On Laravel before 12.72 and 13.43 the `email` rule read an address of any length in full, in a time that grows with the square of its length, although the length had already refused it. The guest form needs no sign-in, so anyone could send such a request. The check of the address now stops at its length. The reporter reads the same message as before. The address of a signed-in reporter is held to 254 characters the same way before it becomes the Reply-To of the report mail. A longer one gets no Reply-To, and the mail goes out without it.

## [0.40.1] - 2026-12-19

### 🐛 Fixed

- **A channel settles once on a store made of several stores as well.** The claim that makes each channel settle once was set with `add()`, which asks only the store that takes the write. On a failover store, or a store of the application's own that writes to one store and reads from several, a claim a later store took while the first refused writes went unseen once the first took writes again: the channel settled a second time, `ReportDelivered` or `ReportDeliveryFailed` fired twice, and the attachment counter stepped down twice, so the files could go while another channel still needed them. The claim is now asked for before it is set, and behind a failover store in each of its stores by name.

## [0.40.0] - 2026-12-18

### ✨ Added

- **`ChannelRegistry::describe()` says how every channel stands toward a report, outside a request and without writing to the log.** It returns a `ChannelDescription` for every registered channel and every key under `visual-feedback.channels`: whether it is registered, switched on, for some requests only, and available, with what building or probing it threw. A channel for some requests only is not asked whether it applies or is available, since both depend on the request. A check before a deploy can ask it where `channels()` answers for the request being handled and logs every channel it leaves out.

### 🐛 Fixed

- **The inline form starts at the edge of its column.** It took the `margin: auto` that centers the modal, so on a page whose heading and text start at the column's edge the form stood in the middle under them. An open non-modal dialog now has no margin of its own, and the modal is centered as before.

### 📚 Documentation

- **The README says that a report no channel can carry is not confirmed to the reporter.** It said that such a report still showed the success screen, while the widget tells the reporter that the report did not go through. The testing page tells the rejections that show the decoy success screen from those that show a message.
- **The installation page asks for the extensions composer.json requires**: `intl` is not among them. The start page names Livewire 4.3.4, and the state of the published bundle has five cases.
- **The configuration page describes every block of the file**: `require_authentication`, `not_found_for_guests`, `standalone` and `matomo` are there, and `guests`, which the file no longer has, is gone. The row of `VISUAL_FEEDBACK_SCREENSHOT_MAX_BYTES` says that the browser scales a capture down to it.
- **The page on the trigger and the Boost skill count the twelve props of the widget**, and the skill's table has a row for each. The skill says that any spelling of an address reaches its reports through `visual-feedback:forget`.
- **The page on the report browser names the one Alpine directive its templates carry**, and the page on delivery channels names `PrivacyNoticeContentSource`.
- **The page on delivery channels writes the report mail out below its picture**, the start page describes the widget down to its Send button, and the pages on testing and on the integration contract say what holds rather than how the package's own checks run.
- **The configuration page lists every setting without an environment variable, and only those.** `screenshot.dark_fallback_color` and `metadata.max_value_length` have one, and the row of that variable in the table of environment variables names them. `attachments.mimes` and `database.table` have a row now, and every other such setting names the page that describes it. The page on the trigger names the `position` prop of the standalone component, and the page on abuse protection names `AbuseGate`, the contract an application's own gate implements.

## [0.39.0] - 2026-12-14

### ✨ Added

- **The floating button of the framework-free tree stands on a lift in the bottom corners.** A bar at the foot of the screen, such as a cart bar or a cookie banner, covered it, and only a rule of the host's own against the corner class could raise it. `--vf-fab-lift` raises it now, and without it the button takes WireKit's `--wk-fab-lift`, as WireKit's own corner buttons do. It also carries WireKit's `data-wk-scroll-inset` and, in a bottom corner, `data-wk-fab-lifted`, so where WireKit's script runs, a field with focus comes to rest clear of it and the band a page lifts by leaves it out. Nothing moves on a page that sets neither property.

  **Upgrade:** nothing. A rule of the host's own that raised the button against a corner class can give way to `--vf-fab-lift`.
- **`cache.state_store` names the store the delivery bookkeeping and the erasure records live on.** The receipt of each channel, the claim that makes it settle once, the attachment counter and the records of `visual-feedback:forget` lived in the default store, where the `cache:clear` or `optimize:clear` of a deploy took them: a channel could settle a second time, the attachments of a report could go while another channel still needed them, and a report of an erased reporter that was still on the queue could be delivered after all. `VISUAL_FEEDBACK_STATE_STORE` names a store of its own, and `PruneExpiredCacheKeys` prunes it as well. Unset, everything stays in the default store.

  **Upgrade:** nothing. A published config file gains the key through the merge of the service provider; set it to a store that keeps its entries and that a deploy does not flush.

### 🐛 Fixed

- **After a migration of the package fails on MySQL or MariaDB, the session gets its own lock wait back.** The three seconds a migration bounds it to went back only when a migration ended, and now they go back as well when the next migration starts or the command ends.
- **The pruner of expired keys deletes only the files a file cache store wrote, finds them under a path that holds `[`, `*` or `?`, and no longer stops when another process deleted a file at the same moment.** A file that stays and cannot be read or deleted stops the prune with an error that names the file.
- **`TableLookup::qualified()` counts a table as `exists()` does.** A view, a sequence or an index under the name of a table no longer gets that table's schema in front: its name comes back unchanged, as for a table no query finds, so a schema lookup or an `ALTER` meant for the table never reaches another relation.
- **The privacy notice starts open in every form.** The plain widget, the WireKit form and both standalone forms showed the text of the notice folded, the WireKit form because the kit's collapsible starts closed unless told otherwise. Each of the four now starts open and can still be folded, also where a host sets the kit's default for a collapsible to closed.
- **After a delete in the report browser, the focus rests on the line that says the report is deleted.** The row with the button that held the focus disappeared, and the browser put the focus on the document body, so a keyboard reader started again at the top of the page, in both trees. The line renders in the request of the delete alone and takes the focus there.
- **`visual-feedback:forget` erases by an address given with a space before or after it.** A copied address often brings one along. The query found the stored reports under the trimmed spelling, and the comparison of each row with the address as given then left every one of them in place, while the deliveries still queued for that address were withheld as erased. The command now trims the address, the guest address and the reporter id before it looks anything up.
- **A refused upload reads in the package's own words and names the file it refused.** The check that runs as a file lands answered with the host's validation lines, such as "The attachments field must not have more than 5 items." or "The attachments.0 field must be a file of type: …", in English wherever the host translated nothing. It now gives the lines the package already used after a submit, in all seven locales: the count, the type and the size of an attachment, with the file named as it was uploaded, and a screenshot that is no PNG or too large.
- **A guest email address that is only too long is refused with the length message on every supported Laravel release.** Laravel 12.72 and 13.43 refuse an address over 254 bytes in the `email` rule itself, and that rule ran before the length, so a reporter whose address was only too long read that it is not a valid email address. The length is now checked first.

### 📚 Documentation

- **The configuration page and the Boost skill say what a switch does with a spelling that names neither on nor off.** Every switch reads through `EnvSwitch::read()`, so such a spelling stops the boot with an error that names the variable, and neither text said so. Both now do, with `(true)` and `(false)`, which switch, and `empty`, `(empty)`, `null` and `(null)`, which keep the default like a missing line.
- **The pages on delivery channels and on privacy and the Boost skill name every store the daily pruner reaches.** `PruneExpiredCacheKeys` deletes the expired files of a storage store as it does those of a file store, and in place of a failover store it prunes the stores behind it. The pages named only the database and the file store, and the skill only the database store.

## [0.38.0] - 2026-12-06

### ✨ Added

- **`php artisan about` says whether `visual-feedback:prune` and `visual-feedback:sweep-orphans` are scheduled.** The package schedules neither, and an application that leaves them out keeps every stored report past `retention.reports_days` and every attachment file no report references. The Visual Feedback section now has a line for each: `NOT SCHEDULED` when no entry of the scheduler names the command, and for the prune the window, or why nothing is due.

### 🐛 Fixed

- **The mail channel reads a sender of `0` as none, as Laravel's mailable reads it.** With `visual-feedback.mail.from.address` set to `0`, the channel turned itself off, while the mail would have gone out with the sender Laravel gives the mailer, because a mailable skips a sender for which `empty()` is true. The channel now takes that sender instead, `mail.from.address` or the `from` of the mailer's block, and holds it to the same rules as any other.

### 📚 Documentation

- **The installation guide says what a long task that Lighthouse names after `visual-feedback.iife.js` holds.** Lighthouse names a task after the first script it finds in it. On a page with 500 Alpine components, no entry point of either bundle runs for 50 ms or longer, and the guide says how to compare a run without the capture bundle.

## [0.37.1] - 2026-11-30

### 🐛 Fixed

- **The mail channel no longer accepts a report it cannot send.** A recipient or a sender that was no address, such as `reports@`, left the channel available, so a report was accepted and the reporter thanked, and the mail then failed in the worker until its attempts ran out. The channel counts as available only while `mail.to` and the sender the mail goes out from pass the rule the reporter's Reply-To address meets. That sender is `mail.from.address`, or where that one is empty the sender Laravel gives the mailer: the `from` of the mailer's own block in `config/mail.php`, or `MAIL_FROM_ADDRESS`.

  **Upgrade:** nothing while the recipient and the sender are addresses. A mail channel that goes idle after the update logs that it reported itself unavailable, and the cure is a recipient or a sender the check accepts, in `VISUAL_FEEDBACK_MAIL_TO`, in `VISUAL_FEEDBACK_MAIL_FROM_ADDRESS` or as the mailer's sender.

## [0.37.0] - 2026-11-28

### ⚠️ Breaking

- **The Turnstile driver refuses a token whose verdict names no action.** It refused a token issued for another widget's action and let one through whose verdict carried an empty action or none. Only a token issued for the form's own action, `visual-feedback`, passes now. The shipped view always sends that action, so a host that renders the widget through the package notices nothing.

  **Upgrade:** a view of the host's own that renders the Turnstile widget sends `data-action` with the value of `\Pushery\VisualFeedback\Abuse\TurnstileAbuseGate::ACTION`. Without it, every report from that view is refused as a failed challenge.

### 🔧 Changed

- **Every reporter address is stored in lower case, and `visual-feedback:forget` reaches it in any case.** The database channel stored an address as it was typed, and on PostgreSQL and SQLite `forget` found a report only under that spelling, so an erasure request with the address of an account in its usual form left a guest report sent as `Ada@Example.com` in place. The channel now stores the address in lower case, and `forget` asks for the requested address as given and in lower case, both on the `reporter_email` index. The new migration `0001_01_01_000004_fold_reporter_emails_in_visual_feedback_reports_table.php` folds the addresses already stored.

  **Upgrade:** copy the new migration from `vendor/pushery/visual-feedback-for-laravel/database/migrations/optional/` into `database/migrations/` and run `php artisan migrate`. Until it has run, a report stored earlier is reached by the spelling it was submitted with. The migration cannot be rolled back, because the case each address was submitted in is kept nowhere, and its `down()` says so. An export of a person's reports that reads the table asks for the address in lower case.

### ⚡ Performance

- **A start of the console builds none of the package's commands.** `visual-feedback:forget`, `visual-feedback:prune` and `visual-feedback:sweep-orphans` carry `#[AsCommand]` with the name of their signature, so Laravel keeps each in the map of its loader and builds it only when it runs. Before, every start of a host's console built all three through the container, for each run of the schedule, each queue worker and each `artisan` call, whatever ran.

### 🐛 Fixed

- **Removing an attachment in the WireKit form hands focus to the attachments field.** With uploads staged on S3 the form lists the queued files itself, and the dialog that removes one closed with its row gone and with it the button that opened it, so focus fell to the page's `<body>`. A host that publishes the WireKit views and checks its views for this found the dialog without a focus target. The dialog now hands focus to a group around the upload field and its list, which stands after every removal, the last one included.
- **The standalone widget asks Cloudflare for its Turnstile script only once the form is open.** It carries its form in the closed dialog from the first byte of a cached page, and the Turnstile container in that form loaded Cloudflare's script at once, so a page that only carried the widget contacted Cloudflare and started a challenge for readers who never opened it. The script now waits until the container is drawn, which a container in a closed dialog is not. The Livewire widget renders its form only with the round trip that opens it, so it asked only then already.

## [0.36.0] - 2026-11-27

### ✨ Added

- **Cloudflare Turnstile ships as an optional challenge.** With `VISUAL_FEEDBACK_ABUSE_TURNSTILE_SITE_KEY` and `VISUAL_FEEDBACK_ABUSE_TURNSTILE_SECRET_KEY` both set, `abuse.driver` at `builtin` becomes `turnstile`: the form shows the widget in both view trees, and each report needs a token that Cloudflare's siteverify accepts, checked after the floor. Either key alone changes nothing, and a driver chosen in the configuration keeps its meaning. A missing or expired token is refused visibly, and the widget issues a new one. When Cloudflare cannot be reached or refuses the secret key, `abuse.driver_on_error` decides, `open` by default. Under a content security policy, `script-src` and `frame-src` need `https://challenges.cloudflare.com` before the keys are set.

### 🔧 Changed

- **The WireKit views say why three of their form fields are drawn without the kit.** The two honeypots and the file field of the standalone widget each stand after a `{{-- raw field: … --}}` comment that gives the reason, so a host that publishes the views and checks them for fields WireKit could draw finds these three declared. Nothing on the page changes.
- **A failed attempt clears its challenge token and dispatches `visual-feedback:challenge-reset`.** A token is verified once, and the abuse check runs before validation, so the next attempt sent a spent one and failed for that alone. The Livewire tree now tells a challenge widget to issue a new token after a failed attempt, as it did between two reports, and the standalone form does so after every attempt it sent.

## [0.35.0] - 2026-11-26

### ✨ Added

- **The scripts can come from the package itself, under a digest of all four files.** `VISUAL_FEEDBACK_UI_SCRIPTS=route` (`ui.scripts`) has the package serve the widget's four scripts at `/visual-feedback/script/<digest>/<file>`, with no publish step. A server that holds other bytes answers that address with `no-cache`, so where several servers switch to a release one after the other, no cache keeps an older file under a newer address. `published` stays the default, and `ui.assets` wins over both. `PublishedBundle::status()` reports the new state `served-by-route`, and the **Published bundle** line of `php artisan about` says the package serves the scripts itself.

### 🔧 Changed

- **A switch set to a spelling that says neither on nor off stops the boot.** This holds for every switch of the config that reads its variable through `EnvSwitch::read()`, from `VISUAL_FEEDBACK_ENABLED` to `VISUAL_FEEDBACK_UI_ASSETS_INTEGRITY`. A value such as `ture` kept the value the package ships. The boot and `config:cache` now stop with an `InvalidArgumentException` that names the variable, the value as written and every spelling for on and off. A missing or empty line and `empty`, `(empty)`, `null` and `(null)` keep the shipped value, as before. `webhook.include_reporter` and `matomo.enabled` read their values as they did.

  **Upgrade:** a host whose `.env` gives one of these variables another spelling corrects it, or deletes the line to keep the default.
- **Removing an attachment from the WireKit form asks first.** Where the form lists the queued files itself, the trash button is red and opens WireKit's alert dialog, and its Remove button takes the file out of the report, as the house conventions of WireKit 2.74 hold a removal to. The plain form removes a file at once, as before. A host that published the package's translations adds `widget.remove_file_dialog.title`, `widget.remove_file_dialog.description` and `widget.remove_file_dialog.confirm`.

### 📚 Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, in the README and on the start page of the documentation.

## [0.34.1] - 2026-11-24

### 🔧 Changed

- **`symfony/console` is a declared dependency.** The commands escape what they print with its output formatter. Every Laravel version the package supports installs the component already, so no installation resolves differently.

### 🐛 Fixed

- **`visual-feedback:forget`, `visual-feedback:prune` and `visual-feedback:sweep-orphans` print their messages as they stand.** Symfony's console formatter read a part of a message that looks like a style tag as styling and dropped it, in the reporter an erasure names or in a line a host overrides in its translations.
- **The guest's form hands the name of each contact field to its script whole.** The standalone form built a JavaScript string around the name of the field in the binding of its invalid state, `vfInvalid('…')`, so a quote in a name would have closed the string early, and an application whose suite holds every view to encoded arguments found the published copy red. The WireKit tree passes the name through WireKit's `AlpinePayload`, and the plain tree reads it from the control itself.

### 📚 Documentation

- **The documentation says that the `octane` store of Laravel Octane is out of the pruner's reach.** The store keeps an expired entry in a table of a fixed number of rows, `octane.cache.rows`, until its key is written again or the server restarts, and the scheduler, where the pruner runs, sees an empty store. Once the table is full, writing a new key fails, so the documentation advises against making `octane` the default cache store of an application that runs this package.
- **The documentation names a third way a guest can choose the address the rate limit counts.** Below `laravel/framework` 12.73.0 on 12.x and 13.43.0 on 13.x, an application that trusts no proxy and whose web server answers any host name takes a header the visitor sends as the mark of a Forge or Vapor proxy (GHSA-559m-v249-7qw2). The section on the guest bucket says so, with the three ways out it names: a newer framework, a list of trusted proxies, or a web server that answers only the application's own host names.

## [0.34.0] - 2026-11-22

### ✨ Added

- **`PruneExpiredCacheKeys` also prunes behind a `failover` store and a `storage` store.** Both of these Laravel cache drivers leave expired entries behind as a database or a file store does. A failover store writes each entry into the first of its stores that answers, so the pruner goes through each of its stores once. A storage store lays its files out on a filesystem disk the way a file store does in its directory, and the pruner deletes the expired files the store laid out there and leaves every other file on the disk alone.
- **`not_found_for_guests` answers every request of the widget without an account with `404`.** A host that draws the widget only behind its own sign-in could still be reached by a guest: an update reaches the component through its own snapshot, so a page that outlived its session kept the widget working, and without `require_authentication` its report arrived as a guest's. With `VISUAL_FEEDBACK_NOT_FOUND_FOR_GUESTS=true`, the page that mounts the widget, every update of it and both endpoints of the standalone widget answer a request without an account with `404`, as a page answers a guest it does not serve, and everything `require_authentication` does applies too. It ships off: with it on, a page that draws the widget for a guest answers that guest with `404`.

### ⚡ Performance

- **`@include('visual-feedback::style')` links the widget's stylesheet as a file instead of writing it into every page.** The package serves it at `visual-feedback/stylesheet/<digest>.css` from a route of its own, outside the `web` group so the answer sets no cookie, and a browser keeps it until the sheet changes, because a changed sheet gets a new digest. A page used to carry the whole sheet with every response, 12 KB on the WireKit tree alone. Under a content security policy the link needs `style-src 'self'` or the nonce it carries, which the include passes on as before. **Upgrade:** nothing, unless a page has to carry the sheet itself: `@include('visual-feedback::style', ['inline' => true])` writes it there, and `VISUAL_FEEDBACK_UI_STYLESHEET=inline` does so for every include. A published copy of `style.blade.php` keeps writing the sheet inline; the rules now stand in `stylesheet.blade.php` and `stylesheet-wirekit.blade.php`, which `vendor:publish --tag=visual-feedback-views` copies beside it.
- **A modal leaves its form out of a page's first response and brings it with the round trip that opens it.** The widget sits in the layout and so in every response, and its form was most of its weight, 39 KB of the 45 KB the WireKit tree wrote, for a dialog few visitors open. The first response carries the dialog and its heading; until the fields arrive, the plain tree shows a short loading note and the WireKit tree the kit's spinner. An inline widget shows its form at once, as before. A challenge view that is configured but missing is reported by the render that shows the form, so a page whose modal stays closed logs no warning for it. **Upgrade:** a host's own test that reads the fields of a modal widget opens it first: `->call('markOpened')` on the Livewire test, or a wait for the form after the click on the trigger in a browser test.

### 🐛 Fixed

- **The empty report browser says no report was sent yet where no filter is set, and offers to clear filters only where one is.** It said "No report matches these filters." and showed "Clear filters" on a first visit, so a reader looked for a filter that was not set.

## [0.33.0] - 2026-11-21

### ✨ Added

- **`VisualFeedback::cspStyleHashes()` names the hashes of the two style blocks a capture writes.** A capture of the DOM stage writes a block that holds animations still and the renderer's block that hides the real pseudo-elements into its copy of the page, and the copy is held to the page's policy. Under a nonce both blocks carry it. A policy that admits inline styles by hash lists these two in `style-src`; without them the browser refuses both, animations keep moving while the copy is drawn, and the renderer cannot hide the real pseudo-elements while it draws its own.

### 🔧 Changed

- **`PruneExpiredCacheKeys` clears a file store as well.** Beside the expired rows under `visual-feedback:` in a database store, it now deletes the expired files of a file store, which names its files by a hash of the key and so cannot tell the package's from the application's; the store already treats each of them as missing. Redis, Memcached and every other store that expires entries itself stay untouched. The call in the schedule stays `Schedule::call(PruneExpiredCacheKeys::class)->daily();`.

### 🐛 Fixed

- **A page left with a typed report asks first.** The form of the WireKit tree was no region of WireKit's unsaved tracker, so a reload, a closed tab or an address typed in lost a typed message without a question. The form is a region now, `x-wk-unsaved.until-saved.confirm`: only a send that comes back without a validation error counts as saved, so the screenshot and the attachments, which send requests of their own while the report is written, do not count the typed fields as saved. A Discard in the dialog now clears the typed fields and the category, as the word says, through the new `discardEntries()` the WireKit tree calls on `wirekit:modal-dismissed`; a screenshot and the attachments stay, because the dialog asks only about its fields. After a send or a discard nothing asks. A host that published the WireKit views adds the attribute to its form and the listener to its widget.

### 🔒 Security

- **An erasure record no longer names the person to whoever reads the cache keys.** `visual-feedback:forget` kept its record under a plain SHA-256 of the address or the id, and a cache key is what an error tracker records, so a guessed address could be tested against it, one hash per guess, and a match told that this person had asked to be erased. The record is now an HMAC under the application key, and a record made before a rotation of `APP_KEY` still holds while the old key stays in `APP_PREVIOUS_KEYS`.

  **Upgrade:** a record kept before this release is not read any more. Where `visual-feedback:forget` ran within the last `retention.reports_days` days and a delivery for that person may still wait in the queue or among the failed jobs, running the command again for the same person records the erasure under the new key.

### 📚 Documentation

- **The comments of the migration that creates `visual_feedback_reports` say what is true of `jsonb()` and of the index on `mode`.** They called `jsonb()` PostgreSQL-only, which Laravel translates on every engine, and said `mode` stays without an index, which a later migration of the same release adds. Nothing in the schema changes; a republished copy carries the corrected comments.
- **The configuration names the key of the guest rate limit as it is.** The comment above `metadata` still said the limit keys on a SHA-256 of the guest's address, which 0.32.0 replaced by an HMAC under the application key. A copy of the configuration published before this release keeps the old sentence; the documentation already named the keyed hash.

## [0.32.0] - 2026-11-20

### ✨ Added

- **`PruneExpiredCacheKeys` deletes the expired entries the package leaves in a database cache store.** The database store deletes an expired entry only when its key is read again, and the delivery receipts, the claims that make each channel settle once, the erasure records and the rate-limit counters are written for one report or one visitor and are not read again, so on that store each one stayed a row of the cache table for good. Scheduled with `Schedule::call(PruneExpiredCacheKeys::class)->daily()`, it deletes the expired entries under `visual-feedback:` from the default store and from the store of the rate limiter, wherever either is a database store, a thousand rows to a statement. On any other store it does nothing.

  **Upgrade:** an application on the database cache store adds `Schedule::call(PruneExpiredCacheKeys::class)->daily();` to `routes/console.php`, with `use Pushery\VisualFeedback\Support\PruneExpiredCacheKeys;`. On any other store there is nothing to do.

### 🔧 Changed

- **`Support\MigrationLocks` is internal.** 0.23.0 added it as public API, for a migration of this package that alters a table and is published into an application. No migration of this package calls it, so the class leaves the public API: an application that calls it from a migration of its own keeps working until a later release changes or removes it.

### 🐛 Fixed

- **A redaction attribute configured with a line feed at its end falls back to the default.** `screenshot.redact_attribute` can come from a double-quoted `.env` value that ends in a line feed, and the name passed the check with it, so the capture and the report browser looked for an attribute no element carries. Such a name now counts as one no element can carry, like a name with a space, and the package's own `data-visual-feedback-redact` applies, as it does for every name the check refuses.
- **A form of the standalone widget opened before the application key was rotated still sends.** Its form token was checked against `app.key` alone, so for the two hours a token lives, every form opened under the old key was refused once the key changed. The token is checked against `app.previous_keys` as well now, as Laravel checks its own signatures, while it is still signed with the current key.
- **A channel or an abuse driver named only by digits works.** PHP stores a name such as `7` as an integer key, and the check whether a channel is on and the failure mode of an abuse driver that errored take the name as a string. A report failed with a type error before it reached any channel, and a driver that errored failed the submission instead of opening or closing as `abuse.drivers.<name>.on_error` says.
- **The report browser built on plain Blade titles its empty states.** With no report to show, or without the reports table, it showed the explaining sentence alone, where the WireKit view titles it "Nothing to show" or "No reports table". Both views title it now, one level below the title of the browser, so a screen reader moving by heading finds it in either.

  **Upgrade:** a copy of the report browser view published before this release keeps the old markup; publish it again to take the titles.

### 🔒 Security

- **A guest's address is keyed with the application key in its rate-limit key.** The key held a plain SHA-256 of the address, which anyone undoes for IPv4 by hashing every address, and a rate-limit key is a cache key, which an error tracker records. It is an HMAC under `app.key` now. The counters of guests start anew once with the deploy.

### 📚 Documentation

- **The examples import every class they name.** Four examples of the documentation and two of the Boost skill named a class their `use` lines left out: the abuse gate and the Slack channel of the application, its `User` model, `Livewire` and the report widget. Copied as they stood into a file with those lines, they failed on a class PHP could not find.
- **The README and the installation page say what the tests cover and what WireKit is for here, without the stock phrase.** The installation page closed the list of the databases the suites run on with a promise about Laravel Cloud that no test of the package checks, and now names them as the databases Laravel Cloud runs. The README says the widget's second view tree is built with WireKit, where it promised a component library without setup.
- **The page on placing the trigger names the address the standalone routes answer under in `routes/api.php`.** Laravel loads that file under its own prefix `api`, and the example named the routes without it. The component finds them by their route names, so it was never affected.
- **The pages name what loses the bookkeeping of a delivery and the erasure records, and which stores keep them.** Both live in the default cache store, which loses an entry when it evicts it, when `cache:clear` or `optimize:clear` flushes it, or when it restarts without persistence. A lost claim lets a channel settle twice, a lost receipt can keep a report past its retention window, and a lost erasure record lets a delivery still queued store, mail or post an erased report. The pages on delivery channels and on privacy and retention, and the Boost skill, recommend the database store or Redis with `maxmemory-policy noeviction` and `appendonly yes`, and Memcached only with `-M`.

## [0.31.0] - 2026-11-14

### 🔧 Changed

- **The views write the limit of the message counter through `WidgetTexts::count()`.** Four views called `number_format()` with the thousands separator of the catalog themselves, so a host that published them carried that formatting in its own copy. The count reads the same, the help lines of the fields use the same method, and a host that published the views takes the call from the views of the package.

### 🐛 Fixed

- **A refusal while the report counter is down no longer tells the reporter they sent too many reports.** With `abuse.on_error` set to `closed`, a counter the server could not read refused a report as a reached limit, and the widget said the reporter had sent several reports and should try again in 60 minutes, a wait it made up. A refusal for a limit that carries no wait says the general sentence `widget.error` now; a limit that was reached still names its wait.
- **The report mail reads as text, not as a log.** The subject and the message stay fenced code, which keeps what a reporter typed inert and exactly as typed, and the mail theme now sets that code in the face and size of the text around it instead of the client's monospace. The lists of a label and a value, who reported it and the report's context, stand without bullets, and a label in the table of technical details keeps its line, where "Viewport width" and "Capture method" broke after their first word.
- **The report mail names its attachments.** Under "1 attachment" stands each file by its name, where the line gave a count alone.
- **The report mail says in words how the browser captured the picture.** The capture method reads "Screen capture" or "Drawn from the page", in every language of the package, where it showed the browser's own `native` or `dom`. A stage the mail has no word for is shown as it came.

  **Upgrade:** a copy of the mail view or of its theme published before this release keeps the old lines; publish them again to take these.

## [0.30.0] - 2026-11-13

### 🔧 Changed

- **Every button of the widget, the editor and the report browser has a fill.** The secondary buttons of the plain view tree, such as capturing, retaking and attaching a screenshot, the editor's tools, removing an attached file and the buttons of the report browser, drew the panel's own background inside a border, so they read as outlines. They fill with the new `--vf-surface` now, light gray in the light scheme and dark gray in the dark one, and keep their border. On the WireKit tree the editor's tools fill with `--color-wk-bg-muted`. A host that overrides the `--vf-*` colors can set `--vf-surface` as well.
- **The floating button is the size of a touch target.** `--vf-fab-size` ships `2.75rem` instead of `3.5rem`, so the button no longer stands out as the largest thing on the page. A host that set the property keeps its own size.
- **The open widget fits a desktop window.** The panel's height cap is `56rem` instead of `40rem`, so on a desktop the whole form stands in it and no hint is cut in the middle of its sentence. On a phone the cap is still the screen.
- **The facts of a report in the report browser stand as a grid,** each name beside its value, instead of the browser's own list with every value indented under its name.
- **The attachment field's button has a fill** in the form of the panel's other buttons.
- **The buttons of the WireKit tree take their surface from WireKit.** Nineteen buttons set the soft surface themselves, so they drew a gray tint where the application's buttons are filled. They name an intent now and nothing else: the main action of a state or of a row in the accent, "Open" in the report browser among them, every other one neutral.
- **The report browser's four filters stand in one row in the WireKit tree,** mode, category, from and to, each label and control on one line with its neighbors', and the row breaks only where the room runs out.

### 🐛 Fixed

- **The report browser and the report mail say when a report arrived as a reader writes it.** The browser showed the moment as the database holds it, "2026-11-13 03:40:20", and the mail as a machine reads it, "2026-11-13T03:40:20+00:00", beside the mode "modal" and a dark mode of "false". The browser writes "Nov 13, 2026 3:40 AM" now and keeps it on one line, the mail adds the time zone, both in the language of the screen or the mail, the mail names the mode as the browser does, "Dialog", and a yes-or-no detail reads "Yes" or "No".
- **The report browser names a report's category and mode in words.** Its list, its filters and a report's facts showed the stored values, "bug" and "modal", where the widget shows "Bug". They show the category's label and the mode's now, in every language of the package, and a value without a translation reads as its own words. Under a picture the card names its file rather than its storage path; where no picture shows, the path stays, because a host needs it to fetch the file.
- **The crop of the screenshot editor is framed by a line that shows on any picture.** Its outline was a white line alone, so on a light picture, while the crop still took all of it and there was no shade outside to tell its edge by, only the eight handles showed. The outline is a dark line over a light one now, in both views.
- **The selects of the widget and the report browser draw their arrow away from the edge.** Blink set the native arrow against the border, and the text stood close to the other edge. Every select of the plain view tree now draws its own arrow `0.875rem` from the edge, the text stands as far in, and a forced-colors mode keeps the native arrow.
- **The report browser's filters stand as one row of one height.** The date fields came out taller than the selects beside them, so their labels stood higher than the others. Every filter is as high as a select now, and the labels stand on one line.
- **A row's actions in the report browser stand at its end,** on one line and on the middle of the row, beside text that stood at the top of its cell before.
- **The character counter shows its limit before the script runs.** Until the counter's component starts, and on a page captured without scripts, it read a bare "0"; it now reads "0 / 50,000" from the start, in both view trees.

## [0.29.1] - 2026-11-11

### 🐛 Fixed

- **The German texts set the dash as German writes it.** Nine of them set the em dash between words, two on the form every visitor sees ("Danke – dein Feedback wurde gesendet.", "Aufnahme fehlgeschlagen – bitte versuch es noch mal.") and seven on the console. German sets the en dash with a space on each side, and so do they now. A host that published the German catalog takes the nine lines over by hand.
- **The inline form grows with the page instead of scrolling in a box of its own.** In the plain view tree the inline panel kept the modal's height cap of 40rem and scrolled inside it, so on a contact page the form ended at its attachments and Send sat under the box's edge. Inline, the panel now has no cap and nothing in it scrolls on its own. The modal keeps its cap, which holds Send above a phone's browser bar.

### 🔒 Security

- **A report filed from a magic-link invitation stores its path without the token.** Once `pushery/email-magic-link-for-laravel` has invitations on, `magic-link/invitation/{token}` signs a person in, and a host that renders that screen in its own layout carries the widget there. The stored `url` is now `magic-link/invitation/{token}`, as it already was for the magic link itself. Without `url_query` the stored path never had the signature, so the token could only be used where an application keeps the query.

### 📚 Documentation

- **The documentation shows the widget, the report and the editor it describes.** The overview shows the widget open over a page, the page on placing the trigger shows the floating button and the inline form, the page on capture shows the screenshot editor with a crop and two marks, the page on delivery channels shows the report mail, and the page on the report browser shows a report open with its screenshot. Each image is rendered from the package itself, nothing in it drawn by hand.

## [0.29.0] - 2026-11-09

### 🔧 Changed

- **The WireKit tree needs WireKit 2.70 or newer.** 2.70 is the release whose modal scrolls in its body alone, so the report dialog shows one scrollbar in a short window, and the package's own rule that hid the panel's scrollbar is gone. **Upgrade:** an application that serves the WireKit tree needs `pushery/wirekit` 2.70 or newer. Below it, `auto` falls back to the plain tree.

### 🐛 Fixed

- **The submit button of the WireKit form shows the pending state of the kit while a report is sent.** It names `loading-target="submit"`, so its spinner turns and the button is marked for as long as the request runs. Livewire already disabled it, but without the spinner a reporter saw nothing happen. **Upgrade:** nothing to do for an application that has not published the WireKit views. One that has publishes them again with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`, or adds `loading-target="submit"` to the submit button of `livewire/_report-form.blade.php`.
- **No view of the package takes the focus with `autofocus` any more.** The two standalone forms and the modal of the plain widget carried it on their heading, and an application that published the views took the attribute into its own markup. The widget's script now focuses the heading once a dialog is shown, through `x-ref="heading"`, so a screen reader still announces the dialog by its name first. **Upgrade:** nothing to do. A view published before keeps its `autofocus` and works as it did; publishing the views again with `--force` takes the new form.

## [0.28.0] - 2026-11-08

### 🐛 Fixed

- **The list of the files attached to a report is announced as a list.** The stylesheet takes the markers off the list, and VoiceOver on iPhone and iPad reads a list without markers as plain text, saying neither that its entries form a list nor how many there are. The list carries `role="list"` now, in the plain view and in the WireKit view. An application that published either view keeps its own copy, and adds `role="list"` there or publishes the view again (`--tag=visual-feedback-views` or `--tag=visual-feedback-wirekit`).

### 🔒 Security

- **The package requires Livewire 4.3.4 or later.** Livewire 4.3.0 to 4.3.3 carry a DOM-based cross-site scripting in their client-side state handling (CVE-2026-81887, `PKSA-bgw4-5zmg-2njg`). The report widget and the report browser are Livewire components that run in the host's Livewire, so an application on one of those releases was exposed through them. The floor was `^4.3` and is `^4.3.4`. The authorization bypass in `#[Authorize]` that Livewire 4.4.8 fixes (`PKSA-xhv3-nr94-h8db`) does not reach this package, because none of its components uses that attribute, so the floor does not move to 4.4.8.

  **Upgrade:** `composer update` brings Livewire 4.3.4 or later. An application held below 4.3.4 cannot install this version.

## [0.27.0] - 2026-11-07

### 🔧 Changed

- **The widget reads and sends only the metadata fields `metadata.collect` names.** It measured every field of its own list and sent them with each request of the component, and only the server dropped what the list leaves out, so a field an application had taken out of the list still left the browser. The config island of `<x-visual-feedback::scripts>` now carries the list, and the widget reads nothing else. The server keeps filtering what arrives.

  **Upgrade:** nothing to do for an application that has not published the views. One that has publishes them again with `php artisan vendor:publish --tag=visual-feedback-views --force`: a published `scripts` component carries no list, and until it is published again the widget reads every field as before while the server keeps the listed ones.

### 🐛 Fixed

- **A screenshot whose only content is fine detail is no longer refused as blank.** The check for a blank capture looked at every eighth pixel in each direction, so a one-pixel border and the dots of a password field could sit wholly between the pixels it looked at, and a capture that held nothing else failed with `capture produced a blank image`. A capture whose sampled pixels are all blank is now read in full before it counts as blank.

## [0.26.0] - 2026-11-04

### 🔧 Changed

- **`connection_type` is no longer collected unless an application adds it.** 0.25.0 put it on the shipped `metadata.collect`, so an application without a published `config/visual-feedback.php` began storing the connection type of every report with that update, while the upgrade note spoke only to applications that had published the file. A report from a signed-in member carries the account, which makes the connection type personal data, and the shipped list holds what a bug report needs. The widget still sends it, and the server keeps it where `metadata.collect` names it.

  **Upgrade:** an application that relies on `connection_type` adds it to `metadata.collect`, in a published `config/visual-feedback.php` or with `config()->push('visual-feedback.metadata.collect', 'connection_type')` in the `boot` method of a service provider, and names it in its privacy notice. See [The connection type is opt-in](https://docs.pushery.com/visual-feedback-for-laravel/privacy-and-retention#the-connection-type-is-opt-in).

### 🔒 Security

- **A password field that a show-password toggle has revealed stays masked in a screenshot.** The DOM stage drew an input's value as bullets only while its `type` was `password`, so a field that WireKit's `x-wirekit::password-input` or any other toggle had switched to `text` appeared in the screenshot as typed, and the marker was the only way to keep it out. The capture now treats such a field as the masked one it was, where its `type` left `password` after the page loaded or its `autocomplete` is `current-password` or `new-password`: the DOM stage draws it with bullets, and the native stage covers it with a black box. A secret in a field that never was a password field still needs `data-visual-feedback-redact`.

  **Upgrade:** nothing to do.

## [0.25.1] - 2026-11-04

### 🐛 Fixed

- **The report browser marks the subject of a report for the screenshot redactor.** The subject in the list and the title of an open report carry `screenshot.redact_attribute` now, in both trees, as the name, the address and the message do since 0.25.0. A reporter writes the subject as freely as the message, guests among them, so a report filed from the browser in a host's console carried the subjects of the listed reports in its screenshot.

  **Upgrade:** a host that published the report browser's views publishes them again, or puts `$redact` on the subject cell of the list and on the title of the detail the way the shipped views do.

## [0.25.0] - 2026-11-04

### ✨ Added

- **A contact form shows signed-in reporters the identity fields too.** `fields: ['signed_in' => true]` shows a signed-in reporter the name, email and phone fields, filled from the account and held to their modes as a guest's are. The account stays the reporter; a changed name or address is where the reply goes, in the mail's Reply-To and under "Reply to" in the mail, and a phone number is stored with the report. Without the key a signed-in reporter sees no identity fields, as before.

- **The privacy notice can be a text in the form, and a widget can ask signed-in reporters too.** A source implementing `PrivacyNoticeContentSource` hands the form the text of the notice for each widget name, and the form shows it above the checkbox, folded, with the tick required on that text alone. `privacy.ask` set to `everyone` asks signed-in reporters as well, for every widget or for one under `privacy.instances`, as a contact form does. The block now renders exactly where submit demands the tick, also where every identity field is off.

- **A report carries the connection type, and one widget can keep the query of its page.** `connection_type` joins the shipped `metadata.collect`, the effective type the Network Information API reports in Chromium browsers and empty elsewhere. The sealed `urlQuery` mount prop keeps the query of `url` for a page whose filters are its query, or drops it where `metadata.url_query` keeps it. The referrer stays its origin: the path of the page before is where a reset or magic-link token travels.

  **Upgrade:** `connection_type` is collected from this version on. A published `config/visual-feedback.php` keeps its own `collect` list, so an application that published it adds the key there to collect it, and names it in its privacy notice.

- **A widget can speak in its own words and keep its own limits.** The `texts` mount prop takes this widget's heading, button, confirmation, failure line, category label, rate-limit sentence and failed-challenge sentence, `messageMaxLength` lowers the longest message for this widget, and `rateLimit` opens a pot of its own for every widget of one `instance` name, counted on top of the built-in limits and never instead of them. All three are sealed with the other mount props. See [A contact form beside the feedback widget](https://docs.pushery.com/visual-feedback-for-laravel/placing-the-trigger#a-contact-form-beside-the-feedback-widget).

- **A rate limit and a failed challenge say what happened.** Both showed the generic failure line. A rate limit now says when the reporter may send again, in minutes rounded up, and a failed challenge asks to try the check again.

- **The Matomo event of a report can be named, switched off, and skipped.** `matomo.event` sets its category and action, with `{mode}` for the widget's mode, `matomo.instances` overrides both for a widget mounted with a declared `instance` name, `matomo.enabled` switches tracking off with the analytics package installed, and `matomo.skip` names an invokable class that leaves a report out, an administrator's for example. Without any of them the event is `visual-feedback`, `submit` and the report's category, as before. See [The Matomo bridge](https://docs.pushery.com/visual-feedback-for-laravel/delivery-channels#the-matomo-bridge).

  **Upgrade:** a subclass of `MatomoBridge` that overrode `recordSubmission()` to rename the event is no longer called by the listener, which calls `track()` with the configured names. Set the names in `matomo.event` instead, or move the override to `track()`.

- **The plain tree can follow the application's dark mode.** With `ui.dark_mode` set to `class`, the widget turns dark while `ui.dark_selector`, `.dark` by default, matches `<html>` or an element around it, instead of following the operating system. A light application on a dark system keeps a light widget, and the browser's own controls on the widget switch with the colors through `--vf-color-scheme`. See [Dark mode](https://docs.pushery.com/visual-feedback-for-laravel/view-trees#dark-mode).

- **The report browser takes the level of its title from a host page that has one.** `<livewire:visual-feedback.report-browser :heading-level="2" />` renders the title as `h2`, and `0` renders none, so a page with its own header no longer carries two `h1`. The empty states and an open report stand one level below the title, as they did below the `h1`.

- **A widget instance can mail under its own sender name and subject.** `mail.instances` takes, per `instance` name, a `from_name` and a `subject` pattern with `{category}`, `{subject}` and `{name}`. The address stays `mail.from`, every part is held to one line, and a widget without a name keeps the configured sender and subject.

- **A channel's backoff takes a list, one wait per retry.** `channels.mail.backoff`, `channels.webhook.backoff` and `channels.database.backoff` take a list of seconds besides one number, `[30, 120, 300]`, and the queue repeats its last entry. A value that is neither falls back to 30 seconds, as before.

- **The report mail links a context entry to its URL, names its identifier, and labels the technical table in the mail's language.** A context entry's `url`, from the `context` prop or a context provider, becomes a link on its value when it is an absolute http or https URL, and its `identifier` stands in parentheses after it. The technical table names each metadata key in the mail's language, and a key a host collects on its own keeps its headline.

- **Two modal widgets on one page open one at a time.** Every modal widget listened for `visual-feedback:open`, so a page with the page-wide widget and a second one with its own context opened both dialogs on one click. A widget takes an `instance` name now, `<x-visual-feedback::trigger>`, `<x-visual-feedback::fab>` and `<x-visual-feedback::standalone>` take one to aim at it, and an open event names it in its detail, `{ instance: 'project' }`. An event that names an instance opens the widget of that name, and one that names none opens the widget without a name, as before. The WireKit modal of a named widget carries its name.

### 🔧 Changed

- **The report browser's filters stand two to a row.** In the WireKit tree mode stands beside category and from beside until, each label, control and message aligned with its neighbor's, under each other on a phone, and the reset keeps its own width. The plain tree lays them side by side already.

### 🐛 Fixed

- **A screenshot no longer makes Chrome warn about repeated canvas readbacks.** The check whether a capture came out blank, and the one whether a native frame is a single color, read the captured canvas in bands, and that canvas's context was created by the renderer or the capture without `willReadFrequently`, so every band was a readback, and Chrome wrote "Multiple readback operations using getImageData are faster with the willReadFrequently attribute set to true" into the console of the page. Each band is drawn into a canvas of its own, made for reading, and read there, which keeps the memory at one band.

- **A guest's report from an inline widget on a cached page arrives instead of vanishing.** An inline widget anchored its time trap only when it rendered, in the session that rendered it. On a page a full-page cache served, that was someone else's session, so the visitor's session held no open time, the trap refused every submission as a form that cannot say when it was opened, and the visitor saw the decoy success while nothing was delivered. The first focus into the inline form now anchors the trap where the session holds no anchor, and never moves one that is there.

### 🔒 Security

- **A widget's `instance` name is sealed with its other mount props.** It decides the sender and subject under `mail.instances`, the analytics names under `matomo.instances` and the pot a widget's `rateLimit` counts in, so a request that rewrites it is undone from the sealed copy, as a write to `context` is.

- **The report browser marks what it shows of a reporter for the screenshot redactor.** The name in the list, the name and the address in the detail, and the message carry `screenshot.redact_attribute` now, in both trees. The browser renders in a host's console, a page the widget appears on, so a report filed from there carried the data of other reporters, guests among them, in its screenshot. A configured name that no element can carry, one with a space or a quote in it, falls back to `data-visual-feedback-redact` in the capture and in the browser alike.

  **Upgrade:** a host that published the report browser's views publishes them again, or puts `$redact` on the elements that show a reporter the way the shipped views do.

### 📚 Documentation

- **The testing guide says how a per-instance prop answers a write.** It said each one was locked and that setting one in a test threw. A write is undone instead, from the copy sealed at mount or by the clamp on the value, and the guide's example asserts the mounted value in the submitted report.

## [0.24.2] - 2026-11-01

### 🔧 Changed

- **An empty line keeps the default of four more switches, the mail channel among them.** `VISUAL_FEEDBACK_CHANNEL_MAIL=`, `VISUAL_FEEDBACK_FIELD_SUBJECT=`, `VISUAL_FEEDBACK_SCREENSHOT_EDITOR=` and `VISUAL_FEEDBACK_RETENTION_PRUNE_DELIVERED_ONLY=` read a set but empty variable as false, as the master switch did before 0.24.1. With the other channels at their defaults, an empty mail line left every report undelivered and nothing said so, and an empty pruning line deleted reports no channel had delivered. They read like the master switch now: an empty value takes the default, and `false`, `off`, `no` or `0` still switch off. `VISUAL_FEEDBACK_WEBHOOK_INCLUDE_REPORTER=` keeps reading an empty value as false, so an empty line never adds the reporter's name and email to a payload that leaves the application.

  **Upgrade:** a host that relied on an empty value to switch one of the four off writes `false` there. A published config keeps its own reading until it is published again.

### 🐛 Fixed

- **The message counter passes `wirekit:csp-audit` from WireKit 2.70.0.** Its four `x-data` attributes, in both view trees and in the standalone form, wrote the locale with `@js()`, the encoder for a `<script>` block, which the audit of WireKit 2.70.0 refuses in an attribute whatever the value holds. The WireKit views now write it with `AlpinePayload::from()`, the plain views, which render without WireKit, with `json_encode()`. The counter reads the same locale, quoted `"de"` instead of `'de'`.

  **Upgrade:** an application that published the views publishes them again, with `php artisan vendor:publish --tag=visual-feedback-views --force` for the plain ones and `--tag=visual-feedback-wirekit --force` for the WireKit ones.

## [0.24.1] - 2026-10-31

### 🔧 Changed

- **An empty `VISUAL_FEEDBACK_ENABLED=` keeps the widget on.** The master switch read a set but empty variable as false, so an empty line in a server's `.env` switched the widget off, and nothing said so: no report arrived, which looks like nobody having anything to report. It reads like the protective switches now. An empty value takes the default, and `false`, `off`, `no` or `0` still switch the widget off.

  **Upgrade:** a host that relied on an empty value to switch the widget off writes `VISUAL_FEEDBACK_ENABLED=false`. A published config keeps its own reading until it is published again.

### 🐛 Fixed

- **A screenshot or an attachment whose temporary file is gone is answered at its field, and the report stays in the form.** Livewire deletes temporary uploads older than a day whenever a component finishes an upload, and an application may clear them sooner, so a report sent from a form left open overnight met a file that was no longer there: reading its size threw, storing it threw, and the submit ended with a 500. The widget now takes such a file out before anything reads it and names the field, the screenshot or the attachments, with a sentence saying it expired; an attachment that is still there stays queued, and what the reporter wrote is kept.
- **The stylesheet partial no longer leaves a Livewire morph block open.** `visual-feedback::style` opened its stylesheet in both branches of the `@if` that decides the nonce. Livewire writes no morph markers inside a style element and pairs each closing tag with the last one opened, so in the view of a Livewire component it wrote the start marker of that `@if` and no end marker, and its morph cannot add a node to a block without an end. A layout that includes the partial in its `<head>`, outside any component, was not affected. Each branch now opens the stylesheet in one tag, which carries the nonce only when there is one; without a nonce the tag reads `<style >`.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=visual-feedback-views --force`, for the stylesheet partial.

- **A screenshot no longer shows the report form when the dialog has only just opened.** The widget hid its own surfaces on the page before the renderer copied it, and a surface the page rendered again between the two was drawn: the first capture after a page load could show the form instead of the page. The surfaces are hidden in the copy as well now.
- **Text in a screenshot wraps as it does on the page, in Safari as well.** The renderer's copy of the page laid out a face from a CSS `@font-face` rule with its fallback when it had not asked for the face yet, so a line of prose could wrap differently, and everything below it moved by a line. The copy loads the faces the page has loaded before it is drawn, for three seconds at most.
- **The sender of a report is named when `APP_NAME` is not set either.** `mail.from.name` fell back to `APP_NAME` without a default of its own, so with neither variable set the mail arrived from a bare address. It falls back to `Laravel` now, as the framework's own mail config does.

### 🔒 Security

- **A form that takes no file no longer hands out an upload address.** Livewire signs an address for whatever property a request names and checks only that the component takes uploads at all, so a widget whose form took no attachment (`attachments.max_files` at 0) and no screenshot (`screenshot.strategy` at `off`) still gave every visitor an address to store files under until it expired. The widget now answers that handshake with 403 for every property its form does not take, the end of an upload included. The attachments keep their address while a file is allowed, and the screenshot while the capture is offered.
- **An erasure holds on a cache that hands numbers back as text, Redis among them.** `visual-feedback:forget` leaves a marker, and the delivery jobs withhold a report whose reporter it erased. The marker was read as an integer only, while Redis returns a stored number as a string, so on Redis no marker ever matched, and a report still queued, backing off or retried from the failed jobs was stored, mailed or posted after the erasure. It is read as a number now.

### 📚 Documentation

- **The Boost skill names the `visual-feedback-lang` and `visual-feedback-views` publish tags**: it named every other tag the package registers and left these two out, so the way to publish only the translations or only the views was missing from it. Nothing else changes.
- **The comment on `ui.assets_integrity` in the config names all four bundles the switch writes a digest for**: the two script tags, `visual-feedback-widget.iife.js` and `visual-feedback.iife.js`, and the renderer and the editor the capture bundle appends from the same origin. It spoke of the two script tags only, so a host judging from it whether a CDN that rewrites the renderer tolerates the switch got the wrong answer. A published config keeps the old comment until it is published again; nothing else changes.

## [0.24.0] - 2026-10-23

### ✨ Added

- **A notice of the host's above the fields, in both widgets.** `notice` on the Livewire widget and on `<x-visual-feedback::standalone />` takes a sentence such as who reads a report and who gets a copy. It stands below the heading, is rendered as text, and the dialog names it in `aria-describedby`, so a screen reader reads it when the panel opens. On the Livewire widget it is sealed with the other mount props. Without it both widgets render as before.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=visual-feedback-views --force` before it uses `notice`.

- **A channel can hold for some requests only, without a warning everywhere else.** A channel that implements the new `Contracts\AppliesToTheRequest` is asked `appliesToThisRequest()` before `isAvailable()`, and `false` skips it for that report with a debug line. Until now a channel for one tenant, host or shop could only answer `isAvailable()` with `false` elsewhere, and every report from there logged the warning about an incomplete configuration, which buried a real one of the same wording. `isAvailable()` keeps its meaning and its warning.

- **The widget for a page without Livewire has a WireKit form.** While the WireKit tree is served, `<x-visual-feedback::standalone />` draws its fields, buttons and alerts with WireKit's components instead of falling back to the plain markup. It keeps the native dialog, the ids and the field names, so it opens, sends and marks a rejected field as before. On such a page Alpine comes from WireKit's `csp` bundle through `@wirekitScripts`. The `visual-feedback-wirekit` tag publishes the new view with the others.

  **Upgrade:** an application that published the WireKit views republishes them with `php artisan vendor:publish --tag=visual-feedback-wirekit --force` to get the new form.

### 🐛 Fixed

- **A request that writes `null` into a property of the widget or the report browser no longer answers 500.** Livewire sets a typed property that does not take `null` by unsetting it, and the hook or the render that read it afterwards failed with an error that reached the application's error tracker, for every such request and from any guest on a page that renders the widget. Each property now gets its default back first; `mode` gets the configured shape, as for a widget placed without one.

- **With `attachments.max_files` at 0, no form offers a file field.** The server refused every file, while the Livewire widget in both view trees and the widget without Livewire still showed the field under a hint of "up to 0 files". The field and its hint are now left out, as the capture block is when `screenshot.strategy` is `off`.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=visual-feedback-views --force`.

### 📚 Documentation

- **The comment on `ui.assets` in the config names all four bundles a host uploads**, and when each is requested: the widget bundle always, the capture bundle while screenshots are on, the DOM renderer when a screenshot is taken, and the editor when a reporter edits one. It named two since the renderer moved into a file of its own. A published config keeps the old comment until it is published again; nothing else changes.

## [0.23.0] - 2026-10-22

### ✨ Added

- **`Support\MigrationLocks::bound()` bounds how long a migration waits for a lock.** A migration of this package that alters a table calls it first in `up()` and `down()`: on PostgreSQL the transaction then waits three seconds for its lock and holds it thirty at most, on MySQL the session waits three seconds. An ALTER that cannot take its lock fails instead of stalling every query behind it, and running the migration again is the remedy. A published copy of such a migration calls it from the application's namespace, so it is part of the public API.

- **A regional locale reads the package's catalog of its language.** The catalogs ship per language, and Laravel's translator asks for the given locale and then for `app.fallback_locale`, so an application running `pt-BR` or `pt-PT` showed the package's strings in the fallback language. The package now wraps the translation loader so that a regional locale of the `visual-feedback` namespace reads its language, `pt-BR` from `pt` and `en-GB` from `en`, a region nobody listed included. A catalog published for the region under `lang/vendor/visual-feedback/` wins over the language key by key. Every other namespace keeps Laravel's lookup.

- **The widget works on a page without a session and without Livewire.** `<x-visual-feedback::standalone />` renders the configured form from the configuration alone, so a page served from a shared cache keeps one copy for every visitor. When the form opens it fetches a form token signed with the application key, which carries the moment the time trap counts from, and it sends the report with its attachments and the screenshot in one request. The capture, the editor, the honeypot, the rate limits and a configured challenge are the same as in the Livewire widget, and reports reach the same channels. `StandaloneRoutes::register()` adds the two routes without a session or CSRF token, and registering them is the opt-in. `VISUAL_FEEDBACK_STANDALONE_TOKEN_TTL` sets how long a token stays valid, 7200 seconds by default.

  **Upgrade:** nothing for the Livewire widget. An application that serves the bundles from `public/` gets the standalone component's script with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **A captured screenshot can be cropped before it is attached.** The preview offers Edit beside Attach, which opens the capture in an editor: the reporter drags the crop or its handles, moves and resizes it with the arrow keys, or types four percentages, and Apply puts the cropped picture in the preview, fitted to `screenshot.max_bytes`. Only that picture is uploaded, and the report's technical details carry `screenshot_edited: true`. Cancel and Escape close the editor without applying and keep what was set for the next opening. The editor is a file of its own, `visual-feedback-editor.iife.js`, fetched the first time somebody presses Edit, and `VISUAL_FEEDBACK_SCREENSHOT_EDITOR=false` takes the button away.
  **Upgrade:** an application that serves the bundles from `public/` gets the new file with `php artisan vendor:publish --tag=visual-feedback-assets --force`. One that serves them from its own origin or a CDN uploads `visual-feedback-editor.iife.js` beside the other three, and a `script-src` that lists paths lists it too. Published views take the Edit button, and the mail's note that the flag is the browser's word, with `php artisan vendor:publish --tag=visual-feedback-views --force`.

- **The screenshot editor marks what a report is about.** Beside Crop it offers an arrow, a line, an ellipse, a rectangle and a freehand line, in five colors and three widths. A mark is drawn with the pointer, or made from the keyboard by pressing a tool's button, which puts it in the middle of the picture; it is moved by dragging or with the arrow keys, resized by its handles or with Shift, and Delete removes it. Undo and Redo step through every change, and Apply draws each mark into the picture with a light seam under its color, so it reads on a dark page and on a light one.
  **Upgrade:** nothing beyond the cropping entry above. The marks travel in the same file, and the same `php artisan vendor:publish --tag=visual-feedback-views --force` brings their styles to published views.

### 🔧 Changed

- **In the WireKit tree, Attach under the screenshot preview is the one green button.** It is a filled success button, and Edit, Discard and Retake share one neutral soft look, where the four had carried three shades of gray.

  **Upgrade:** an application that published the WireKit tree republishes it with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`.

- **The WireKit tree needs WireKit 2.69 or newer.** 2.69 is the oldest release this version supports, and from 2.66 a soft button takes the shade of the surface it stands on, which the soft buttons of the report dialog and the report browser rely on. `ui.variant = auto` serves the plain tree below it.
  **Upgrade:** an application that serves the WireKit tree needs `pushery/wirekit` 2.69 or newer. Below it, `auto` falls back to the plain tree.

- **The legal-consent bridge reads the published version from legal-consent's own cache, and needs legal-consent 0.45 or newer.** With `privacy.source = legal-consent` the guest checkbox takes its sentence through `ConsentManager::publishedVersion()`, which legal-consent caches and drops when a version is published, so a version you publish reaches the checkbox at once instead of within a minute, and the bridge keeps no copy of its own. A refusal or a locale with nothing published is still logged at most once a minute.
  **Upgrade:** with `privacy.source = legal-consent`, update `pushery/legal-consent-for-laravel` to 0.45 or newer. On an older release the checkbox carries the built-in sentence and a warning is logged.

- **The report browser draws Clear, Open and Close as buttons.** They were `ghost`, with neither border nor fill, so they read as text, and Open sat beside the filled Delete in every row. They are `soft` and neutral now, the surface the report form already gives every action other than its main one.
  **Upgrade:** an application that published the views gets the change with `php artisan vendor:publish --tag=visual-feedback-views --force`.

### 🐛 Fixed

- **A short window shows one scrollbar in the WireKit panel, not two.** The form scrolls in the modal's body, and the panel around it no longer scrolls beside it.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=visual-feedback-views --force`, for the stylesheet partial.

- **A second press on a button whose request is still running is no longer sent again.** Livewire queues a press made during a request and sends it afterwards, so a second press on Delete in the report browser deleted the same report twice, and a second press on the remove button of a queued file removed the next one. Delete, Open, Close and Clear in the report browser and the remove button of a queued file are disabled while their own call runs, in both view trees.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=visual-feedback-views --force`, or with `--tag=visual-feedback-wirekit` for the WireKit tree.

- **The button that removes an attachment in the WireKit form shows the trash icon, named in a tooltip.** It showed the character `×`, with its name only in `aria-label`, and a published view cannot be restyled by the application that publishes it. It shows WireKit's `trash` icon now, keeps its name as visually hidden text, and sits in a tooltip that shows the name.

## [0.22.0] - 2026-10-17

### ✨ Added

- **Each channel takes its number of attempts from the environment.** `VISUAL_FEEDBACK_MAIL_TRIES`, `VISUAL_FEEDBACK_DATABASE_TRIES` and `VISUAL_FEEDBACK_WEBHOOK_TRIES` set `channels.mail.tries`, `channels.database.tries` and `channels.webhook.tries`, so an application no longer publishes the config to give one channel more attempts than the others. Each defaults to `3`, as before, and a value below `1` or one that is not a whole number falls back to `3`: Laravel reads `0` as no limit at all.

## [0.21.0] - 2026-10-16

### ✨ Added

- **Reports can go through a mailer of their own.** `visual-feedback.mail.mailer` (`VISUAL_FEEDBACK_MAIL_MAILER`) names a mailer from `config/mail.php`, and the mail channel sends through it and checks that it delivers, whatever `mail.default` is. An application whose own mail stays on `array` on purpose, a demo tenant for instance, still receives feedback. Empty keeps `mail.default`, as before.

- **Every field of the WireKit form explains itself.** Name, email, phone, category, subject, message and attachments carry a sentence beside their label, in all seven locales, and the lengths in them are the ones the submission validates against. Each sentence is a catalog line under `visual-feedback::messages.widget.help`, so a host can override it in its own language files. On a touch screen the question mark that opens a sentence takes a 44px tap target, like every other control of the form, while it keeps its size on the page.

### 🔧 Changed

- **The WireKit tree needs WireKit 2.64 or newer.** 2.64 is the release whose labeled fields render a help text beside the label. `ui.variant = auto` serves the plain tree below it.

  **Upgrade:** an application that serves the WireKit tree needs `pushery/wirekit` 2.64 or newer. Below it, `auto` falls back to the plain tree.

### 🐛 Fixed

- **The report mail shows its technical details as a table again.** From 0.19.0 on, every row under "Technical details" ran together into one paragraph of pipes below a lone header: a template comment between the header and the rows left a blank line, and a blank line ends a Markdown table. The comment now stands above the table.

  **Upgrade:** nothing changes for an application that never published the mail view. A published copy takes the fix with `php artisan vendor:publish --tag=visual-feedback-views --force`, or by moving the comment above `<x-mail::table>`.

- **The report store is found on a PostgreSQL connection that stringifies its fetches.** With `PDO::ATTR_STRINGIFY_FETCHES` on, the lookup read PostgreSQL's answer as the string `'1'` and took the reports table for absent: the database channel stopped storing reports, `visual-feedback:sweep-orphans` deleted the attachments of stored reports, and `prune` and `forget-reporter` did nothing while reporting success. The lookup now asks whether a row comes back, and an index, a sequence or a view under the table's name no longer counts as the table.

- **Screenshots and files upload where Livewire stages its uploads on S3.** Livewire refuses a file input with `multiple` when `livewire.temporary_file_upload.disk` is an `s3` disk, so every pick in the report form failed with `S3DoesntSupportMultipleFileUploads`, however many files it held. On such a disk the form now takes one file per pick, and each one joins the list under the field. On every other disk one pick still takes several.

  **Upgrade:** nothing changes for an application that never published the widget views. A published copy takes the fix with `php artisan vendor:publish --tag=visual-feedback-views --force`, or by bringing the `$uploadsOneAtATime` branch around the file input into it.

- **The warning about a missing stylesheet says where the include goes.** `<x-visual-feedback::scripts />` checks for the stylesheet when it renders, so an `@include('visual-feedback::style')` further down the page reads as missing, and the stylesheet arrives a second time. The warning's hint and the installation guide now say that the include comes above the tag.

  **Upgrade:** a layout that logs that warning while it carries the include has the include below `<x-visual-feedback::scripts />`, and moving it above the tag ends the warning.

## [0.20.1] - 2026-10-06

### 🐛 Fixed

- **No false "did not load" message on a page reached by `wire:navigate`.** On the first visit by `wire:navigate` to a page that carries the widget, the two bundles arrive together and run in the order they finish loading, and the one that ran first reported the other one as missing in the browser console, a moment before it arrived. Each bundle now waits until the other one has run or failed to load before it says anything.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

## [0.20.0] - 2026-10-06

### ✨ Added

- **`VISUAL_FEEDBACK_RETENTION_PRUNE_DELIVERED_ONLY` sets `retention.prune_delivered_only` without publishing the configuration.** `false` makes `retention.reports_days` a hard ceiling: a report is deleted at that age even while a delivery is still being retried. The default stays `true`, which holds such a report back until its delivery settles.

### ⚡ Performance

- **The report browser lists the modes for its filter from an index on MySQL.** A fourth optional migration adds an index on `mode`. The browser reads the modes and the categories present in the table on every render, and without an index MySQL read the whole table for each list, about 27 ms each at 200 000 reports. With the indexes on `category` and `mode` it reads only those, and counting the reports of one mode takes about half as long.

  **Upgrade:** if you use the report browser and published the package's migrations before, copy the new one, `0001_01_01_000003_add_mode_index_to_visual_feedback_reports_table.php`, from `vendor/pushery/visual-feedback-for-laravel/database/migrations/optional/` into `database/migrations/` with today's date in place of `0001_01_01_000003`, so it runs after the table it indexes, then run `php artisan migrate`. Do not publish the tag again: where `database.migrations.update_date_on_publish` is on, as it is in the Laravel skeleton since version 11, that writes every migration of the tag a second time under a new date, and `migrate` stops at the table that already exists. If you published the migrations before 0.19.0, take `0001_01_01_000002_add_category_index_to_visual_feedback_reports_table.php` the same way.

### 🐛 Fixed

- **An inset shadow on a rounded element comes back in a DOM-stage screenshot.** 0.19.0 left the inset shadows of an element with a `border-radius` out of the capture, because the renderer it replaced painted them as a band as wide as the radius. The bundled renderer draws such a ring right in Blink and WebKit, so a rounded input with `ring-1 ring-inset`, or a card with an inner highlight, keeps it in the screenshot.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **An attachment whose name starts with a dot is stored and mailed without the dot.** A file uploaded as `.html` was stored as `.png` once its extension was taken from its content, and `ls` and `File::allFiles()` skip such a file as hidden, so the report's directory looked empty to anyone inspecting the disk. Leading dots are now dropped: `.html` is stored as `html.png`, and `.hidden.png` as `hidden.png`.
- **A NUL byte in a report no longer cuts its message short in the database channel on PostgreSQL.** PostgreSQL stores a text value only up to its first NUL byte and reports no error, so a message, subject or guest field that carried one was stored truncated while mail and webhook delivered all of it. A metadata value with one was stored, but every `->>` query over it failed. The byte is now removed from the free-text fields and from the collected metadata before the report is built, so every channel carries the same text.
- **The reports table is found when it sits in a later schema of a PostgreSQL `search_path`.** With `search_path` set to `tenant, public` and the table in `public`, the package looked for the table only in `tenant`, the first schema of the path, and took its store for absent: the database channel skipped every write, `visual-feedback:prune` and `visual-feedback:forget` did nothing, the report browser showed no table, and `visual-feedback:sweep-orphans` deleted the attachments of stored reports once they were older than `orphan_attachments_min_age`. The table is now looked up the way a query finds it, along the whole `search_path`.
- **The screenshot renderer is fetched again when its bytes change.** The two bundles the page loads carry a token of their published bytes in their URL, and the renderer, which the capture bundle loads at capture time, carried none: a browser that had cached it kept that copy after an upgrade and paired it with the new capture bundle, and with `assets_integrity` on the capture failed its integrity check. The capture tag now hands over the renderer's own token as `data-renderer-token`, and the renderer is requested under it.

  **Upgrade:** re-publish the assets with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **A report's attachments stay while a channel still delivers it, even when the cache loses their counter.** The counter that decides when the files of a report sent to several channels are deleted lives in the cache. When the cache evicted it in the moment between checking it and counting it down, the database and Memcached stores answered with `false` and Redis, the file and the array store with `-1`, and both were read as the last channel settling: the files were deleted while another channel could still need them. A counter that vanished now leaves the files to `visual-feedback:sweep-orphans`, as a counter that is missing at the check already did.
- **The screen-share offer reads the page's Permissions-Policy where a browser answers for it under `document.permissionsPolicy`.** The check that withholds the screen share on a page served with `display-capture=()` asked only `document.featurePolicy`, the older name, while the capture's own check already asked the newer one first. In a browser that offers only `document.permissionsPolicy`, such a page was offered a screen share the browser then refused.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **The report browser's filters no longer zoom the page in on an iPhone.** On a host whose text is smaller than 16px, the mode, category and date filters of the plain view tree inherited that size, and Safari on iOS zooms the whole page in when a field below 16px takes focus, and does not zoom back out. They keep 16px now, as the panel's fields do. The WireKit tree's filters already did.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **A long link in a report no longer runs out of the report browser's detail box.** The message keeps the reporter's line breaks and broke lines only at white space, so a link or another long unbroken token ran past the edge of its box on a narrow screen. It wraps inside the box now, in both view trees.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **The done button keeps its distance from "send another" when the two do not fit on one line.** On a phone, longer labels such as the German ones put the done button under its neighbor on the success screen, and in the plain view tree it sat flush against it. Both buttons have space above them now, in both view trees.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **A long line in the report mail wraps on a phone.** The subject and the message are set as code blocks, and the mail themes Laravel ships have no rule for them, so a mail client kept the line in one piece and a long link ran off the edge of a narrow screen. The report mail now uses your configured `mail.markdown.theme` plus one rule that lets those lines wrap.

  **Upgrade:** nothing to do. The rule lives in the new view `mail/theme.blade.php`; if you published the views, the package's copy serves it until you publish it as well.

- **A report is still delivered while the cache is down.** The delivery bookkeeping, the receipts and the attachment counter, lives in the cache, and it was written before any channel took the report, without a guard: with the cache unreachable the submission failed before the mail, webhook or database job was queued, and the reporter saw an error. The bookkeeping is now written as far as the cache allows, a failed write is reported, and every channel still queues its job. Files of such a report are collected by `visual-feedback:sweep-orphans`.

- **A fixed element inside a positioned page frame appears where it was seen.** The DOM-rendered screenshot pins every fixed header, banner or button at its place on the screen, and placed it from the nearest positioned ancestor instead of the page: inside a frame with `position: relative`, it landed shifted by the frame's offset, often outside the picture. It is placed from the page now.

- **A report is not mailed or posted twice when the cache fails right after the delivery.** The mail and webhook jobs write their bookkeeping to the cache after sending, and a cache that refused it failed the job, so the queue's retry sent the report again, up to the channel's `tries`. The job now ends once the report is out, and a new `SettleDelivery` job on the same connection and queue retries the bookkeeping with the channel's `tries` and `backoff`.

  **Upgrade:** nothing to do. While the cache is down, `ReportDelivered` fires when that job gets through, which can be well after the delivery.

### 🔒 Security

- **The redaction attribute covers what a marked region paints outside its own box.** The black box covered the region's own box, and a screenshot showed what lay outside it: a descendant positioned elsewhere on the page, an image placed outside the region, text running over its edge, and the children of a `display: contents` wrapper, which has no box of its own. A marker inside an open shadow root was not found at all, and with `screenshot.flatten_custom_elements` off, a marked custom element with a shadow root kept its content. On the first stage, which photographs the live page, a region inside an open popover, a modal dialog or a fullscreen element was drawn over its black box, and a region that moved while the screen-share picker was open slid out from under it. Each of these is blacked out now. The first stage measures the regions again when the browser hands over the picture.

  **Upgrade:** nothing to do. A marker inside a closed shadow root stays out of reach for script; mark its host instead.

### 📚 Documentation

- **SECURITY.md speaks to your application.** Its section on dependency updates says that the versions in your application come from your own `composer.lock`, how to keep them current and check them with `composer audit`, and which checks the package runs on the ranges it declares. CONTRIBUTING.md names no file that the public repository does not carry.
- **The comments in the shipped source and views say what the code does.** Comments that told the history of a line now state the behavior and the reason for it, emphasis written in capitals reads as ordinary sentences, and the `suggest` entries in `composer.json` say what each floor stands for and what each bridge uses: the webhooks bridge needs the facade and the two bindings it checks for, and the legal-consent bridge only reads. Nothing changes in behavior, and a view you published keeps its old comments until you publish it again.

## [0.19.0] - 2026-10-05

### ✨ Added

- **`visual-feedback:forget` erases a signed-in member by id.** It picked the rows by address alone, and addresses move between accounts: erasing a member who had changed address left the reports under the old one, and erasing a member who took over a reused address took another account's signed-in reports with it. `visual-feedback:forget --reporter=<id>` erases every report of the signed-in member with that id, under any address, and `--guest-email=<address>` adds the guest reports sent under an address. `visual-feedback:forget <address> --guests-only` erases only the guest reports under an address. A delivery still in the queue for one of the erased reports is withheld, as before. `visual-feedback:forget <address>` without a flag works as it did.

  **Upgrade:** if you store reports in the database, publish the `visual-feedback-migrations` tag again and run `php artisan migrate`. A second migration adds an index on `reporter_id`, so the erasure by id does not read the whole table; the migration you published before is left as it is. If you erase members with a query of your own because the command could not, you can replace it with `--reporter`.

- **The widget's script and style tags carry a CSP nonce.** Under a policy that admits scripts and styles by nonce, as `script-src 'nonce-…' 'strict-dynamic'` does, both bundles and the stylesheet were refused: the widget rendered unstyled and did nothing, and the field that catches bots was no longer hidden, so a reporter could fill it in and be thanked for a report that was discarded. The tags now carry the nonce you gave `Vite::useCspNonce()`, the one Livewire uses for its own tags, or one you pass with `<x-visual-feedback::scripts :nonce="$nonce" />` and `@include('visual-feedback::style', ['nonce' => $nonce])`. The renderer the DOM stage loads at capture time carries it too, and so do the style elements the capture writes into its copy of the page.

  **Upgrade:** nothing to do, unless you serve the published assets or published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force` and `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

### 🔧 Changed

- **The widget's Livewire class says that it is not an extension point.** `Pushery\VisualFeedback\Livewire\ReportWidget` is not `final`, and nothing said whether you may extend it. It stays open because the package's own browser tests extend it, but nothing in it is held stable for a subclass across releases. The class and the integration contract say so now. To change what the widget shows, publish its views; to act on a report, use the channels and events.

  **Upgrade:** nothing to do, unless you extended the class. Move that code into published views or a listener.

- **The WireKit form fills one button per state: the main action.** Every button in the form was the kit's filled primary button except "Done", so after a screenshot was taken three filled buttons stood side by side. Now only submitting the report, and "Report another" after it, are filled. Capturing, attaching and retaking a screenshot are the kit's `soft` primary button, and discarding it and "Done" its `soft` neutral one.

  **Upgrade:** nothing to do, unless you published the WireKit views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`, after saving any edits of your own.

- **The WireKit form links the privacy notice from the acknowledgment sentence, as the plain form does.** The checkbox read "I have read the privacy notice." as plain text, with a separate "Read the privacy notice" link underneath. The sentence is now the link, opening the notice in a new tab, and the separate line is gone, along with its translation key `widget.privacy_notice_link`. A click on the link does not tick the box.

  **Upgrade:** nothing to do, unless you published the WireKit views or the translations: re-publish the views with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`, after saving any edits of your own. A published translation keeps the unused key, which does no harm.

- **The Composer manifest names its publisher.** `composer.json` carries an `authors` entry with the publisher's name and homepage, so Packagist and `composer show` say who publishes the package.

- **The DOM stage captures with html2canvas-pro 2.5.0, up from 2.4.1.** According to its release notes, the renderer this package bundles adds conic and repeating radial gradients, mask images, backdrop filters, text clipped to its background, `box-reflect`, `text-emphasis`, `image-set()` and border-image outsets, and fixes shadows, filters, opacity layers, transforms, letter-spaced CJK text and quoted font names. Measured here in Blink and WebKit: an element masked to transparent now comes back as what is behind it, as on the live page, and `backdrop-filter` is still left out of a capture. The integration contract says so, and it no longer promises that `filter: blur()` is dropped: whether a blur survives depends on the engine, so mark a region you need hidden instead of blurring it. Tiled radial gradients keep this package's own fix, and inset shadows on rounded elements are still left out of a capture. The renderer is about 276 KB, up from 246 KB, and is still fetched only when a screenshot is taken.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **The WireKit tree needs WireKit 2.51 or newer.** The report browser now pages its list with WireKit's own pager, which turns pages inside a Livewire component from 2.51 on. With `ui.variant = auto` and an older WireKit installed, the widget and the browser use the plain tree and the log says why, as they already did below 2.50.

  **Upgrade:** to keep the WireKit tree, update `pushery/wirekit` to 2.51 or later. A forced `wirekit` or a published WireKit tree is not checked: update WireKit before you deploy.

### ⚡ Performance

- **A guest's page no longer reads the published legal-consent document on every render.** With `privacy.source` set to `legal-consent`, the widget read the whole document with its text from the database each time it rendered, on every page that carries it and again on every round trip, and logged a notice each time when nothing was published for the guest's locale. The acknowledgment sentence is now read once a minute per tenant, document key and locale and kept in the default cache store, a refusal included, so its log line comes once a minute too. A version you publish reaches the checkbox within that minute.

  **Upgrade:** nothing to do.

- **Checking a submit's files asks the disk fewer questions.** Each stored attachment and the screenshot cost three requests to the attachments disk while the reporter waited: whether the file was there, its size, and its whole content, even for a file its size had already refused. On a remote disk such as S3 the last one downloads the file again. The size now also answers whether the file is there, and a file over its cap is refused without being read, so a file costs one request when it is refused and two when it is accepted. Such a file is refused for its size alone, no longer also for its type, and a file the disk cannot report a size for is refused the way a missing one is, instead of failing the submit with a server error.

  **Upgrade:** nothing to do.

- **The report browser asks once per request whether its table exists.** Every filter change, page, open and delete renders the browser, and each render asked the database catalog four times, five with a report open, and a delete once more. On a serverless database each of those is a network round trip. It asks once per request now.

  **Upgrade:** nothing to do. Views you published call the same method and ask once as well.

- **Filtering reports by category uses an index.** The report browser and the listing recipe in the documentation filter on `category`, and the column had no index, so the browser's count of one category's reports and the newest reports of a rare category each read the whole table. A third optional migration adds the index. Measured on PostgreSQL with 200 000 reports, the filtered count went from 7.4 ms to 1.9 ms, and the first page of a rare category from 4.1 ms to 0.2 ms. `mode` stays without an index: it holds two or three values, its filtered page already walks the `created_at` index, and an index of its own saved about 4 ms on the count.

  **Upgrade:** if you run the database channel, publish the migrations again and migrate: `php artisan vendor:publish --tag=visual-feedback-migrations`, then `php artisan migrate`. The migrations you already have are left as they are, and only the new one runs.

### 🐛 Fixed

- **A tiled radial gradient comes back as tiles in a DOM-stage screenshot.** The renderer paints a radial gradient once, at its first tile, in 2.4.1 and 2.5.0 alike, so a dot grid made of a `radial-gradient` with a small `background-size` came back as a single dot. The bundled renderer is patched at build time to tile it as the browser does, honoring `background-repeat`, and a color stop given in pixels now lands at its distance from the center rather than at half of it.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **The WireKit report browser keeps its headings in order.** Its two empty states, no reports table and nothing to show, were titled `h3` directly under the page's `h1`, so a screen reader moving by heading announced a section that is not there. They are `h2` now. The detail pane names the open report with an `h2` as well, as the plain browser always did; it was no heading at all.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **The report browser names its page.** Routed as a full page with `Route::livewire(...)`, it handed your layout no title, so the tab and the history showed only your application's name. It hands over the title of its heading now, as `$title`. Embedded in a view of your own, the title stays your layout's to set.

  **Upgrade:** nothing to do.

- **Every optional field says so in its label.** Name and email were optional by default and carried no note, while the subject and the phone number said "(optional)", so a reporter had to guess which fields could stay empty. All four carry the note now, in every shipped locale. A field your configuration makes `required` shows the star in place of the note; a required subject or phone number used to show both.

  **Upgrade:** nothing to do, unless you published the language files or the views. Add the note to `name_label` and `email_label` in your published `messages.php`, and re-publish the views you published, `php artisan vendor:publish --tag=visual-feedback-views --force` or `--tag=visual-feedback-wirekit --force`, after saving any edits of your own: they take the four labels from the component now.

- **The character counter keeps counting on a regional locale.** Laravel names a regional locale with an underscore, such as `pt_BR`, and the browser's number formatting reads only `pt-BR`. On such a locale the counter under the message field stopped at its first value, in both view trees, and logged an error on every pause in typing. The widget now hands the counter the hyphenated form, and the counter falls back to the browser's default format for a tag it cannot read.

  **Upgrade:** re-publish the assets with `php artisan vendor:publish --tag=visual-feedback-assets --force` if you serve a published copy of the bundles.

- **A capture that is neither attached nor discarded carries its warning border, in both view trees.** 0.11.0 announced the border, and it showed in neither tree: the rule sat in the plain tree's stylesheet while only the WireKit markup carried its class. The plain tree now marks the block too, in a new `--vf-warning` tone with a value for each color scheme, and the WireKit tree draws it in WireKit's warning text tone.

- **Every required field carries the star the legend explains, in the plain tree too.** The legend under the form explains a red star, and the plain tree put that star on no field. The labels of the required fields carry it now, the guest fields and the subject only while they are required. In the WireKit tree the legend's own star takes the danger tone of the stars WireKit puts on its labels, and the legend is muted like the form's other notes.

  **Upgrade:** nothing to do unless you published the views. A published copy keeps the old markup and stylesheet: re-publish with `php artisan vendor:publish --tag=visual-feedback-views --force` (or `--tag=visual-feedback-wirekit`), after saving any edits of your own.

- **A config file published before 0.9.0 decides the form fields again.** Since 0.15.0 the package fills in the keys a published file lacks, and that reached `fields.<field>.mode`, which is read before the older `fields.<field>.enabled` and `guests.require_<field>`. A file that switched the subject off showed it again, one that switched the phone on hid it, and a required name and email became optional. A field your file describes only in those older keys follows them again.

  **Upgrade:** nothing to do. To move to the current keys, give each field a `mode` in your published file.

- **A webhook answered with a redirect no longer counts as delivered.** The built-in sender does not follow redirects, so a `301`, `302`, `307` or `308` from the receiving end is the whole answer, and the receiver has nothing. The report was still recorded as delivered and its attachments released. Only a `2xx` answer counts now; anything else fails the delivery, and the queue retries it.

  **Upgrade:** check `VISUAL_FEEDBACK_WEBHOOK_URL`. A URL that redirects, such as `http://` to `https://`, has never delivered anything; set the URL it redirects to.

- **`forget`, `prune` and `sweep-orphans` no longer report a deletion that did not happen.** A disk that is not configured to throw answers a failed delete with `false`, and Laravel's default for a disk is not to throw. The three commands deleted the record anyway, the only reference to the files, counted the report as done and ended with exit code 0: `visual-feedback:forget` said "erased" over a screenshot still on the disk. A report whose files could not be deleted now keeps its record for the next run, the command says how many, and it ends with exit code 1, which a scheduler's failure hook sees. Deleting from the report browser keeps such a report too and says so on the page.

  **Upgrade:** nothing to do. If you published the report browser views, re-publish them to get the new notice.

- **An empty `VISUAL_FEEDBACK_MAIL_REQUIRE_DELIVERABLE_TRANSPORT=` keeps the transport check on, and an empty `VISUAL_FEEDBACK_SCREENSHOT_SCALE=` keeps the scale at 2.** `env()` hands over a set but empty variable as an empty string, which the configuration read as false for the check and kept as the scale itself. An empty value now means no value, and only an explicit `false` switches the check off.

  **Upgrade:** nothing to do unless you published the configuration. A published file keeps its own reading of the two variables: re-publish it, or copy the two lines from the package's `config/visual-feedback.php`.

- **The 0.16.0 upgrade note no longer overwrites your configuration.** It told you to re-publish the bundles under the umbrella tag `visual-feedback` with `--force`. That tag also publishes the configuration, the translations and the views, and `--force` replaced your published copies of all three: a `mail.allowed_recipients` list went back to empty, and a widget mounted with one of those recipients then failed to render. The note now names `--tag=visual-feedback-assets`, the command `php artisan about` and the package's log have always named.

  **Upgrade:** if you followed the old note, restore `config/visual-feedback.php`, `lang/vendor/visual-feedback/` and `resources/views/vendor/visual-feedback/` from version control.

- **A screenshot taken with the feedback dialog open shows the part of the page the reader saw.** A dialog that keeps the page from scrolling behind it, as WireKit's modal does, pins the body at `position: fixed` and a negative `top`, which leaves the page's scroll position at 0 for as long as it is open, and the DOM capture runs exactly then. The capture now undoes that lock in its copy of the page and crops at the offset the lock pinned it by. The live page keeps its lock.

- **A screen share that delivers one flat color falls back to the DOM renderer.** A frame that is one color, black most often, is a stream that carried no picture: a protected surface, a share the system blocked, a headless browser. It used to be attached as the screenshot. Under `screenshot.strategy` set to `auto` the capture now falls back to the DOM renderer; set to `native`, it fails as for a blank frame.

- **An invisible challenge provider no longer adds a gap above the first field of the WireKit form.** The form spaces its children by a fixed step and leaves out the honeypot and an empty challenge slot. A provider that renders nothing visible, as Turnstile does in managed mode, fills the slot with elements that take no room, so the slot was no longer empty and the first field sat twice as far below the header. The slot now measures itself, in the plain form and in the WireKit modal alike, and is marked while it has no height, so the step leaves it out until the provider shows something.

  **Upgrade:** nothing to do, unless you serve the published assets or published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force` and `php artisan vendor:publish --tag=visual-feedback-views --force` (or `--tag=visual-feedback-wirekit`), after saving any edits of your own.

- **An inset shadow on a rounded element no longer comes back as a band in a DOM-stage screenshot.** The renderer paints an `inset` box-shadow on an element with a `border-radius` as a band as wide as the radius, on all four sides, so a rounded input with Tailwind's `ring-1 ring-inset` or a card with an inner highlight showed a frame the page does not have. The capture now leaves the inset shadows of a rounded element out and keeps its outer ones. The integration contract said such rings were reproduced; it now describes this.

  **Upgrade:** nothing to do.

- **The WireKit report browser keeps the line breaks of a report's message.** It showed the message through the kit's text component, which collapses white space, so a report written as numbered steps read as one paragraph. The plain tree kept them. Both trees now give the message the same class and the stylesheet keeps its line breaks in both.

  **Upgrade:** nothing to do, unless you published the WireKit views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`, after saving any edits of your own.

- **The WireKit trigger and floating button keep the attributes you pass them.** `<x-visual-feedback::trigger>` and `<x-visual-feedback::fab>` dropped every attribute in the WireKit tree, the documented `class` among them, while the plain tree passed them on. Because `ui.variant = auto` switches to the WireKit tree as soon as WireKit is installed, a `class="md:hidden"` disappeared with the installation of another package. A class, an id, a `data-*` or test hook and the kit button's own props, such as `size`, now reach the button in both trees.

  **Upgrade:** nothing to do, unless you published the WireKit views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-wirekit --force`, after saving any edits of your own.

- **The configuration page no longer promises an off switch for the two per-sender rate limits.** Its table said that `0` switches `VISUAL_FEEDBACK_ABUSE_RATE_LIMIT` and `VISUAL_FEEDBACK_ABUSE_GUEST_RATE_LIMIT` off. Since 0.18.1 the configuration and the abuse protection page say what the package does: a per-sender limit cannot be switched off, and anything below `1` keeps the shipped 30 and 5. The table now says the same. Only `VISUAL_FEEDBACK_ABUSE_GLOBAL_RATE_LIMIT` and the time trap read `0` as off.

- **Every part of the package agrees on the attachments disk when `VISUAL_FEEDBACK_ATTACHMENTS_DISK` is empty or unreadable.** It had four fallbacks that disagreed. With an empty value the widget stored attachments on your application's default disk while the validators looked for them on `local`, so every report with an attachment or a screenshot was refused. With a value that is not a string, the files went to `local` while the mail, the delivery cleanup, `prune`, `forget` and the orphan sweep worked on the default disk: the mail attached from the wrong disk, and an erasure reported done over files it never reached. Every reader now asks one place, which falls back to `local`, the documented private default, and never to the application's default disk.

  **Upgrade:** nothing to do with the shipped configuration. If your environment sets the variable empty, the attachments now go to `local`; set it to the disk you mean.

- **The retention window collects reports again on an installation with the database and the webhook channel.** A stored report recorded each delivery as it stood when the row was written, and with a real queue the webhook job runs after that, so the row said the webhook was pending for good. With `retention.prune_delivered_only` on, the default, `visual-feedback:prune` kept every such report. The stored delivery map is now brought up to date whenever a channel finishes.

  **Upgrade:** reports stored before this release keep the map they were written with. If old reports with a delivery that long since landed should go, run `visual-feedback:prune` once with `retention.prune_delivered_only` set to `false` in your configuration.

- **The report mail renders in the configured application locale when `mail.locale` is empty.** The mail job carried no locale, so it rendered in whatever locale was active where it ran: on the `sync` queue connection the language of the reporter's page, in a worker the one a previous job left behind. The package now reads `app.locale` when it registers, before a request or a job can change it, and the job carries that value. A reporter language that names no locale the package ships falls back to the same value.

- **The Boost skill and the installation page state the size of the two bundles every visitor loads as the ceiling they are held to.** They said ~4 KB and ~16 KB, figures both bundles had outgrown; they now say under 12 KB and under 40 KB. The renderer's ~246 KB was right and is unchanged.

  **Upgrade:** nothing to do.

- **Correction to the entries for 0.4.0, 0.5.1, 0.5.3 and 0.8.0: an expression Alpine refuses is not silent.** They said such a failure throws nothing and logs nothing. The dead control is as described, but Alpine and Livewire log an `Alpine Expression Error` or `Livewire Expression Error` warning in the browser console, and Alpine rethrows the error asynchronously, where an error tracker can collect it. The console messages of both bundles, the log message for an unpublished widget bundle, the Boost skill and the documentation now say so.

  **Upgrade:** nothing to do. If you match the package's log by its text, the error for an unpublished widget bundle now ends with "the browser reports it only in its console".

- **Correction to the upgrade note of 0.15.0: a cached config is merged.** It said a cached config still merges nothing at all. `config:cache` builds the configuration in a fresh application, where the package merges its shipped settings under a published file, and caches that result. What a cached install can lack is a setting added by an upgrade made after it was cached, until `config:cache` runs again.

  **Upgrade:** nothing to do. If you cache your config, the settings 0.15.0 began merging under a published file have applied since your first `config:cache` after that upgrade.

- **Four statements in the documentation are corrected or added.** Under the WireKit tree the stylesheet include renders a smaller sheet, not nothing, with the layout design tokens do not cover, such as the spacing between field groups, the preview and the honeypot's concealment rule; without the include, the scripts component emits it late in the body and logs a warning. On the WireKit trigger a slot is icon markup and the name stays `label`. The WireKit tree supports the browsers WireKit supports, Chrome and Edge 111, Safari 16.4 and Firefox 128 at WireKit 2.63. And the schedule examples run `prune` and `sweep-orphans` with `withoutOverlapping()` and `onOneServer()`.

  **Upgrade:** if your scheduler runs on more than one application server, add `->withoutOverlapping()->onOneServer()` to both housekeeping entries.

- **The `ReportSubmitted` event says when it fires.** Its docblock said it fires before the report is handed to any channel. It fires after: each channel has queued its job by then, and under a sync queue the deliveries have finished. The hook before the channels is `ReportSubmitting`, where a synchronous listener can still reject the report.

  **Upgrade:** nothing to do, unless a listener of yours relies on running before the report mail goes out. Move that one to `ReportSubmitting`.

- **Correction to the entries for 0.6.0, 0.7.0 and 0.8.0: two defaults were Laravel's in name only.** `Referrer-Policy: strict-origin-when-cross-origin` is the browsers' default, not Laravel's: the framework sets no such header. And Laravel's own `config/mail.php` falls back to `Example` for the sender name; it is a new application's `.env.example` that sets `MAIL_FROM_NAME="${APP_NAME}"`. What this package does is unchanged: the referrer is cut to its origin whatever the policy, and the report mail's sender name falls back to the application name.

  **Upgrade:** nothing to do.

- **The configuration's abuse block no longer says the two failure modes ship different defaults.** Its header said the builtin floor's `on_error` and an added driver's have "a different default". Both ship `open`: a check that errors lets the submission through. They differ only in what a key that is missing from the configuration altogether reads as, closed for the floor and open for an added driver, and since 0.15.0 that happens only with a config cached before an upgrade.

  **Upgrade:** nothing to do. If you read the old header as the floor failing closed and want that, set `VISUAL_FEEDBACK_ABUSE_ON_ERROR=closed`.

- **Correction to the upgrade notes of 0.6.0 and 0.8.0: the `?id=` token on a bundle's script tag is not the package version.** 0.6.0 advised reading the version from it. Since 0.8.0 it is a content hash of the served file whenever the bundles are published, and the version only when they are not, so 0.8.0's "nothing to do" was wrong for anyone who followed that advice.

  **Upgrade:** if you read the version from `?id=`, read it on the server instead, with `Composer\InstalledVersions::getPrettyVersion('pushery/visual-feedback-for-laravel')`.

- **A switch missing from a cached config reads as the shipped default.** A config cached before an upgrade can lack a switch altogether. A missing `retention.prune_delivered_only` let the prune delete reports that never reached anyone, and a missing `channels.mail.enabled` switched the mail channel off; both ship on and read as on now. A missing `mail.reply_to_reporter` still sets no Reply-To, deliberately, so that a reporter's address never heads a mail nobody opted into.

  **Upgrade:** nothing to do. Running `php artisan config:cache` after an upgrade remains the way to give a cached install every new setting.

- **The report browser no longer pushes a phone screen sideways.** In the framework-free tree its table took the width its columns needed, and on a narrow screen that was wider than the page, so the whole page scrolled sideways instead of the table. The table now scrolls inside its own frame, as the WireKit tree's table already did, and the visually hidden heading of its actions column stays inside that frame in both trees: it is positioned absolutely, and outside the frame it widened the page by itself, in the WireKit tree with WireKit releases before 2.51.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **A reporter is told when a gate set to fail closed is down.** With `abuse.drivers.<name>.on_error` set to `closed`, a submission is refused while that gate is not answering, and the refusal was a silent one: the reporter saw the success screen for a report that had been discarded, and had no reason to send it again. The refusal is now shown, with the line that asks the reporter to try again, and it still carries `RejectionReason::GateUnavailable` for your listeners.

  **Upgrade:** nothing to do.

- **A mailer whose transport is `null` is no longer skipped as one that drops mail.** Laravel registers no transport by that name, so such a mailer throws when a report is sent, the job retries and the receipt settles `failed`, which is an honest failure with a trail. The mail channel counted `null` among the transports that accept a message and drop it, and skipped itself instead, hiding that trail. `log` and `array` are still skipped. The 0.8.0 notes made the same claim about `MAIL_MAILER=null`, and it was wrong there too: Laravel reads that value as no mailer at all, and a report sent through it fails the same way rather than stopping with a log line.

  **Upgrade:** nothing to do. If you registered a transport named `null` yourself with `Mail::extend()`, the channel now hands reports to it like to any other transport.

- **The plain widget's file field keeps its limit hint after an error.** A files error gave the input a second `aria-describedby`, and a parser keeps only the first, so a screen reader stopped reading the size and count limits at the moment they mattered. The input now names the error and the hint in one attribute. The plain tree's off-screen region that announces the character count also carries the inline concealment the WireKit tree already had, so a layout without the stylesheet no longer shows the count twice.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own.

- **A long file name in a non-Latin script attaches.** The widget kept an attachment's name to 200 characters, but a filesystem counts a name in bytes, 255 at most, and one hundred Japanese characters are 300 bytes. Such a file failed to store, and the reporter read that it could not be found. The name is now capped at 200 bytes and cut between two characters, never inside one.

  **Upgrade:** nothing to do.

- **A listener that throws no longer sends a delivered report a second time.** A listener on `ReportDelivered` or `ReportDeliveryFailed` that threw, and a disk that refused the attachment cleanup, failed the channel's job after the mail was sent or the webhook posted. The retry sent the mail or posted the webhook again and then settled nothing, so the attachments of a report that only went to mail and webhooks stayed on the disk until the orphan sweep. Such an exception now goes to your exception handler, and the delivery is recorded and its attachments released as usual. A receipt that cannot be written still fails the job, and the retry now settles it in full.

  **Upgrade:** nothing to do. A listener of yours on either event is no longer retried with the delivery job: queue it (`ShouldQueue`) if it calls a service that can be down.

- **A delivery receipt no longer goes missing when two writers meet.** The receipts of a report sat in one cache entry that every write read and put back whole. A worker settling the webhook while another settled the mail could put back a map without the other's result, and so could the request recording `pending` for its next channel while a worker settled the previous one. The lost channel then read as `pending`, which `retention.prune_delivered_only` holds back, or was missing altogether. Each channel's status is now a cache entry of its own, and the channels of a report are listed in entries a writer only ever adds to.

  **Upgrade:** nothing to do. Receipts recorded before the update are still read.

- **A WireKit too old for the WireKit tree is reported once a day, not on every request.** With `ui.variant` at `auto` and a WireKit below 2.50.0 installed, the package logged why it serves the plain tree each time the application booted, and under PHP-FPM that is every request, every artisan call and every scheduler tick. The line is now written once a day per installed WireKit version, and still when the cache cannot be reached at boot.

  **Upgrade:** nothing to do.

- **A screenshot can be retaken after the renderer failed to load once.** The DOM capture loads its renderer the first time it runs, and a load that failed, a dropped connection or a blip on the CDN, stayed remembered: every later capture, a retake included, failed at once without fetching again until the page reloaded, and since the bundle survives `wire:navigate`, that could be the whole visit. A failed load is now forgotten, and the next capture fetches the renderer again; a load that worked is still kept.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **Deleting a report in the browser removes the directories its files leave empty.** Every attachment and every screenshot is stored in a directory of its own, and the browser's delete removed the files but not those directories, which then stayed on the disk for good: nothing names them once the report is gone, and `visual-feedback:sweep-orphans` only removes files. `visual-feedback:prune` and `visual-feedback:forget` already removed them; the browser does it the same way now.

  **Upgrade:** nothing to do. Empty directories left by earlier deletes stay where they are; removing empty directories under the attachments directory is safe.

- **The stylesheet check and the published-bundle check answer per request or queued job, also in a long-running process.** Both were bound as singletons and kept their first answer for the life of the process. In a queue worker that renders the widget into several documents, a document without `@include('visual-feedback::style')` got neither the stylesheet nor the warning once an earlier one had included it, and a re-published asset bundle was not measured again. Both are bound `scoped` now, which the queue worker resets between two jobs and Octane between two requests.

  **Upgrade:** nothing to do.

- **`Event::fake()` and `Log::spy()` in your tests see the failure of a delivery channel.** When a channel throws while it delivers, `ReportDeliveryFailed` is fired and the failure is logged. The channel registry held the event dispatcher and the logger it was built with during boot, so a fake or a spy taken in a test after boot saw neither, and your real listeners ran instead. The registry is no longer built at boot at all: a request or a command that delivers no report creates none of the delivery machinery.

  **Upgrade:** nothing to do.

- **Under Octane, a configuration value set for one request reaches the widget.** Octane gives every request its own copy of the configuration, so a value a middleware or a tenant bootstrap sets applies to that request alone. The package's settings and its channel registry kept reading the copy that existed when they were first built, at boot, so such a value went unseen: switching the widget or a delivery channel off for one tenant had no effect. Both read the configuration of the request being served now.

  **Upgrade:** nothing to do.

- **The report browser's WireKit tree pages with WireKit's pager.** It printed Livewire's Tailwind pager, whose palette classes and `dark:` variants ignore the kit's design tokens, under a list drawn entirely from kit components. It uses `<x-wirekit::pagination>` now and still turns pages without reloading, so the filters stay as they are.

  **Upgrade:** nothing to do.

- **The report browser's WireKit tree spaces its sections, its filter fields and the parts of an open report.** WireKit's components carry no outer margin, so the filters, the list and the open report sat flush against each other, and so did the fields inside the filter card and the data, message and attachments of a report. Each group stands in a `<x-wirekit::stack>` now.

  **Upgrade:** nothing to do.

- **A screenshot over `screenshot.max_bytes` is scaled down in the browser instead of being refused after the upload.** The browser was never told the cap, so a capture over it was uploaded, refused, and could only be taken again at the same size: on a large, image-heavy page a reporter could not attach a screenshot at all. The cap now reaches the capture, and a capture over it is scaled down, in up to four passes, before the preview shows it.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **`visual-feedback:prune` refuses a retention window under one day instead of deleting every report.** `retention.reports_days` had no lower bound: `0`, a negative number or a fraction under one put the cutoff at or after the moment of the run, so a scheduled prune deleted every stored report and its attachments. Such a value is now refused: the command names it, deletes nothing and exits with a failure. One day is the smallest window.

  **Upgrade:** nothing to do. If `VISUAL_FEEDBACK_RETENTION_DAYS` is `0` or lower, the scheduled prune now fails instead of emptying the table: set it to one day or more, or unset it to keep reports forever.

- **A signed-in reporter's name and email reach the report even when the user model hides them.** The default reporter resolver read both through the user's `toArray()`, which honors `$hidden` and `$visible`: a user model that keeps `email` out of its JSON responses produced reports without a reply address and without a stored address, and `visual-feedback:forget` could not find them by address. It also computed every `$appends` accessor and serialized the loaded relations on each page that renders the widget. The resolver now reads the two attributes from the user itself, and leaves the model as it was. A `GenericUser`, which Laravel's `database` user provider returns, now resolves its name and email as well, and a cast value that converts to a string is used as that string.

  **Upgrade:** nothing to do. Reports from signed-in members now carry the name and email your user model holds, also where the model hides them from serialization or the guard returns a `GenericUser`. If your privacy notice relied on their absence, update it, or bind your own `ResolvesReporter` to record less.

- **A message of nothing but Unicode whitespace is refused as empty.** Livewire switches Laravel's `TrimStrings` middleware off for its own requests, and the `required` rule trims only ASCII whitespace, so a message of nothing but the full-width space an IME types (U+3000), no-break spaces (U+00A0) or zero-width spaces (U+200B) was accepted, mailed and stored as a report without content, and the reporter was told it was sent. The submission pipeline now trims every free-text field itself before it is validated, the way `TrimStrings` trims a form: such a message is refused as missing, and so is a required subject or guest name of nothing but spaces. A field with real text keeps it and loses only the whitespace around it, and a guest address pasted with a no-break space around it is accepted and stored without it.

  **Upgrade:** nothing to do. The subject, message and guest fields of new reports no longer carry leading or trailing whitespace.

- **A context provider that returns something other than a `ReportContextEntry` no longer costs the report.** `ReportContextProvider::entries()` promises a list of entries, but PHP checks only that the answer is an array, so an entry written as an array with a `label` and a `value` passed the registry and then failed every channel: the stored row, the webhook payload and the mail view each broke on it, and the report was lost instead of its context. Such an entry is now skipped with a warning that names the provider, how many entries it skipped and of which type, and the provider's real entries are kept.

  **Upgrade:** nothing to do. If your log shows the new warning, return `ReportContextEntry` objects from that provider.

- **A field mode the package cannot read shows the field instead of removing it, the phone field included.** `fields.<field>.mode` falls back to something when its value is none of `off`, `optional` and `required`, and the fallback was the field's default. For the phone field that default is `off`, so a host who wrote `VISUAL_FEEDBACK_FIELD_PHONE_MODE=reqired` or `=true` got no phone input and no sign of why. A value somebody wrote that is none of the three words now shows the field as `optional`, for every field; only a mode nobody set, null or blank, takes the default. `true` and `false` are read as `optional` and `off`, the way the widget's `fields` prop and the retired switches read them.

  **Upgrade:** check your field modes if one of them is `false`: such a field is now switched off, where every field but the phone field used to show it as optional.

- **Removing an attachment on an expired session no longer leaves an unhandled rejection in the browser.** The remove button's server call was the one widget call whose failure nobody held: when the round trip failed, a session past its lifetime answering 419 for instance, the browser reported an unhandled promise rejection, one error report per occurrence in every application that forwards browser errors. The call now settles its failure the way opening and resetting the form do. The file stays in the list, as the server did not remove it.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **A sent screenshot no longer stays in the browser's memory for the rest of the session.** The preview of a capture is an object URL over the PNG, an image of the page, and only discarding or retaking a capture released it. An attached capture stays in the preview, so after a report was sent the image outlived the form, and on a site using `wire:navigate`, where the page never unloads, every sent report kept one more. The capture component now releases its preview when it leaves the page.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`.

- **The widget's heading reads as a heading in a Tailwind host.** It was a bare `<h2>` with no rule of its own in both view trees, and Tailwind's preflight gives every heading the size and weight of the text around it: in the plain tree the heading was lighter than the bold field labels below it, and in the WireKit tree's inline card it looked like card text. The plain tree now styles it, and the WireKit tree renders it through the kit's `heading` component, as its report browser already does. The modal header of the WireKit tree styled it already and is unchanged.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`, or with `--tag=visual-feedback-wirekit` if you published the WireKit tree over them.

- **The plain tree's corner radii follow its custom properties, in the widget and the report browser alike.** The widget rounded its fields, buttons, status boxes and previews with a fixed 6px, while the report browser rounded the same kinds of controls with `--vf-radius`, 10px. So the two surfaces did not match, and overriding `--vf-radius` reached the dialog frame and the report browser but not one widget field or button. A second property, `--vf-radius-control` (6px), now rounds everything inside a panel in both surfaces, and `--vf-radius` the panels themselves: the widget's dialog and the report browser's detail pane. The report browser's fields, buttons, error box and preview move from 10px to 6px with it.

  **Upgrade:** nothing to do, unless you published the views: re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force`. If you overrode `--vf-radius` to round the controls, set `--vf-radius-control` as well.

- **The report browser's pager names its directions after time.** The list runs newest first, so its "Next" button led to older reports and "Previous" to newer ones. Both view trees now say *Newer* and *Older*, in all seven languages. The plain tree has a pager of its own for it, styled like the rest of the browser, with the two directions and the page position between them; it used to print Livewire's Tailwind pager, which a host without Tailwind saw unstyled, with numbered page links.

  **Upgrade:** nothing to do, unless you published the views or the language files: re-publish the views with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own, and add `pagination`, `newer`, `older` and `page_of` to your published `browser.php`.

### 🔒 Security

- **A guest's email address can no longer carry a line break into the report mail.** Laravel's `email` rule accepts a comment, a quoted local part and folding whitespace with only a warning, and the address becomes the mail's Reply-To header. With symfony/mime 7.4.0, which the supported version range still allows, a line break inside quotes ended the Reply-To header and started a header of the guest's choosing. Newer releases refuse such an address instead, and the mail failed after the reporter had been told the report went through. The guest email is now refused when it carries whitespace, a quote, a parenthesis, a backslash or a bracket, the forms that let a line break into a header, and the mail leaves out Reply-To for any address that carries a control character or fails that same check, a signed-in reporter's included. The address still appears in the mail body.

  **Upgrade:** nothing to do. A guest address with a comment, quotes or folding whitespace is refused with the email validation message, and so is a local part longer than the 64 characters the standard allows.

- **A reporter's browser language can no longer point the translator at a file.** With `mail.locale` set to `reporter`, the language the browser reported went to the translator unchecked, and the translator turns a locale into a directory and a file name and loads what it finds there. A relative path sent as the language made the submit request load a `messages.php` from outside the lang directory. Only a language tag such as `de` or `pt-BR` is considered now; anything else renders in the application's locale.

  **Upgrade:** nothing to do.

- **A link or an image in the browser's metadata no longer reaches the report mail.** The technical details table and the context list escaped only the column separator, so a page title, a platform string or a context value written as Markdown arrived in the maintainer's mail as a live link or a remote image, a tracking pixel included. Brackets and backslashes are escaped there now. A user agent and an ordinary URL read exactly as before, in the HTML part and in the plain-text part.

  **Upgrade:** nothing to do. A published mail template gets the fix as well, because the escaping lives in the package's `MailCell` class rather than in the template.

- **A failure message no longer carries a webhook URL's path or the reporter's words.** `ReportDeliveryFailed::$message`, the package's own log lines and what a delivery job throws carried the failure's text unchanged. A connection error names the URL it called, and the path of a Slack, Zapier or n8n webhook is its credential; a database error names its statement with the report's values filled in; an HTTP error response carries its body. The queue worker reports what a job throws to your error tracker and keeps it in the failed jobs, so all three ended up there too. A database error now keeps its SQLSTATE, driver code and connection, an HTTP error its status, and a URL its scheme, host and port. `$exceptionClass` stays the original class, and a job throws `Pushery\VisualFeedback\Support\RedactedFailure` in place of a failure whose text had to change.

  **Upgrade:** a listener or an error-tracker rule that matched on the exception class a delivery job throws sees `RedactedFailure` for those three kinds of failure; its `originalClass` property names the one it stands in for. `ReportDeliveryFailed::$exceptionClass` is unchanged. The package suggests `ext-pdo`, which the database case reads from; without it that case cannot occur.

- **HTML that a page lets its users write can no longer change the screenshot settings.** The capture took its settings from the first element on the page that carried `data-visual-feedback-config`, whatever element that was, and passed every key in it to the renderer. A comment field that keeps `data-*` attributes, as DOMPurify does by default, could switch the redaction to an attribute nothing carries, or send the page's images through a proxy of its own. The widget now renders its settings onto its own capture element. The config island counts only as the package renders it, a JSON script, and the last one on the page. From both, only the keys the server renders are taken: `html2canvasOptions`, `useCORS` and `onclone` are options for code of your own.

  **Upgrade:** if you published the widget views, re-publish them, or add `data-visual-feedback-capture="{{ json_encode($screenshotCaptureConfig, JSON_THROW_ON_ERROR) }}"` to the element that carries `x-data="visualFeedbackCapture()"`. A published view without it keeps working from the config island.

- **The redaction attribute blacks out what the DOM capture stage used to leave visible.** Placed directly on an image, a canvas, an inline SVG or a video, the attribute only painted a black background, and the element drew its content over it; a video was not even found, because the renderer rebuilds it without its attributes. A checkbox or radio kept its state. A child of a marked region with a `z-index` of its own, as `relative z-10` gives one, painted over the black overlay. A marked custom element lost the attribute when it was flattened for the capture, and a marked iframe kept its placeholder with the host name. Each of these is black now: a self-painting element is swapped for a black block of its size on the page for the length of the capture, the overlay sits on top of everything in the region, and the flattened element and the iframe placeholder carry the attribute.

  **Upgrade:** nothing to do. During a DOM-stage capture a marked image or video shows as a black block for a moment, the way an iframe already shows its placeholder.

- **The reported page address no longer carries a password reset token or anything else that is a credential.** `url` went to the mail, the stored report and the webhook as the browser's whole address. Filed from a password reset page, that was a working reset link for anybody who read the report; a signed URL carried its signature, and a fragment carried what an implicit OAuth flow or a magic link put there. The fragment no longer leaves the browser. The stored `url` keeps its path, drops its query and any user info, and stores `{token}` in place of each token segment of the routes in the new `metadata.url_token_paths`, which covers Laravel's, Laravel UI's and Jetstream's token routes and pushery's magic links by default.

  **Upgrade:** the stored `url` no longer has a query. To keep it, set `metadata.url_query` to `true`. To mask the token routes of your own application, add them to `metadata.url_token_paths`, starting from `MetadataSanitizer::TOKEN_PATHS`.

- **IPv4 guests behind a dual-stack listener no longer share one rate-limit bucket.** Such a listener reports an IPv4 client as `::ffff:a.b.c.d`. The guest limit truncates an IPv6 address to its `/64`, and for every address in that notation the `/64` is `::/64`, so one guest reaching `abuse.guest_rate_limit` refused every other IPv4 guest. A mapped address is now keyed on its IPv4 form, the same key the plain address gets.

  **Upgrade:** nothing to do.

- **A screenshot is stored only where the widget offers one.** The screenshot is an upload property of the widget, so a client could fill it through Livewire's upload API whatever the page showed. With `screenshot.strategy` set to `off`, `withScreenshot` set to `false`, or an inline widget at its default, the server still stored such an upload and attached it to the mail, the stored report and the webhook. It is now deleted from Livewire's temporary storage as it arrives, and `SubmitReport` drops a screenshot path that a frontend of your own passes while the strategy is `off`.

  **Upgrade:** nothing to do.

- **`visual-feedback:forget` stops the deliveries still on their way, and a failed delivery no longer keeps a readable copy.** Every delivery job carries the whole report. A job still waiting in the queue, backing off after a failed attempt, or retried later from the failed jobs stored, mailed or posted the report again after the command had reported the erasure, and a job that failed for good kept the report in the failed jobs in plain text. The command now records the address as erased, with or without the reports table, and each delivery job withholds a report submitted before that, its files included. The record is a SHA-256 of the address in the default cache store, kept for `retention.reports_days`. The jobs are queued encrypted, and the output names every copy the command cannot reach: the inbox, the failed jobs, and the webhooks platform's delivery log when the platform is installed. A withheld delivery fires `ReportDeliveryFailed` with `Pushery\VisualFeedback\Privacy\ReporterWasErased` as its `exceptionClass`.

  **Upgrade:** the jobs are encrypted with `APP_KEY`, so the processes that queue them and the workers that run them need the same key. Jobs queued by an earlier release still run. A job that failed before this release keeps its report in plain text; if it belongs to someone who asked for erasure, remove it with `php artisan queue:forget`.

- **A switch in a config published before 0.7.0 reads `off` as off.** Such a file still holds `env('…', true)` for its switches, and the package read the word it handed over with a cast, so `off`, `no` and `false` counted as on. `VISUAL_FEEDBACK_WEBHOOK_INCLUDE_REPORTER=off` still sent the reporter's name, email and id to the webhook, a channel switched off with a word kept delivering, and `VISUAL_FEEDBACK_ENABLED=off` left the widget on. Every boolean switch is now read the way the shipped config parses it.

  **Upgrade:** nothing to do. A switch you set to `off`, `no` or `false` in a config published before 0.7.0 is off from this release on, as you set it.

- **A DOM-stage screenshot shows every image with the source the reader saw, even when a dialog holds an image before it.** The capture matched the images on the page to the renderer's copy of the page by their order, but it leaves every dialog out of that copy, open or closed. From the first image the copy did not have, every image took the source of an image before it on the page, so a picture from a closed dialog, such as an avatar or a document preview the reader never opened, could stand in the screenshot where the visible image was. Each image now carries its own source into the copy.

  **Upgrade:** nothing to do, unless you serve the published assets: re-publish them with `php artisan vendor:publish --tag=visual-feedback-assets --force`. While a DOM-stage capture runs, each image on the page carries a `data-visual-feedback-current-src` attribute, which is removed when the capture ends.

- **The report mail marks the capture method as the browser's word.** A report with a screenshot carries `capture_method`, `native` or `dom`, in its technical details, and the documentation called it the way to tell an exact picture from a reconstruction. The value comes from the reporter's browser, though, and the server cannot check it against the file, so an edited image could arrive labeled `native`. The mail now shows the value followed by "(reported by the browser)", and the documentation calls it a hint rather than proof. The stored value is unchanged.

  **Upgrade:** nothing to do, unless you published the views or the language files: re-publish the views with `php artisan vendor:publish --tag=visual-feedback-views --force`, after saving any edits of your own, and add `mail.reported_by_the_browser` to your published `messages.php`.

- **A field you switched off no longer carries a value into the report.** A field whose mode is `off` was only spared its validation. A value passed for it anyway, by a frontend of your own that calls the submission pipeline or by a browser writing the widget's subject, still reached the mail, the database row and the webhook, unchecked and without its length cap. The guest's name, email and phone and the subject are now dropped before the report is built when their mode is `off`, and an `off` subject is no longer refused for its length. A signed-in reporter's name and address come from the guard and stay as they are.

  **Upgrade:** nothing to do. A frontend of your own that passes values for fields you switched off no longer gets them delivered.

- **A widget whose seal was broken no longer falls back to the configuration.** The widget seals the props its tag was given, the category list, the field modes, the context and the capture switch, and restores them on every request. A request that broke the seal on purpose made the widget fall back to the configuration: every configured category, the configured field modes, and the capture back on where the page had switched it off. The capture is now switched off instead, the broken seal stays broken, and the widget refuses to send, asking the reporter to copy their message and reload the page. Rotating `APP_KEY` breaks the seal of every page open at the time, and those pages ask for the same reload.

  **Upgrade:** nothing to do, unless you published the language files: add `validation.form_expired` to your published `messages.php`.

- **The orphan sweep can no longer be pointed at the root of the attachment disk.** An attachment directory that is empty or `/` falls back to `visual-feedback`, but `.`, `./` and `x/..` passed that check, and the filesystem reads each of them as the root of the disk. `visual-feedback:sweep-orphans` then listed the whole disk and deleted every file older than its minimum age that no report referenced: on the shipped `local` disk, the rest of the application's files under `storage/app`. The directory is now read the way the filesystem reads a path, and a value that names the root or climbs above it falls back to `visual-feedback`.

  **Upgrade:** nothing to do, unless you set `VISUAL_FEEDBACK_ATTACHMENTS_DIR` to such a value. New attachments then go under `visual-feedback`. The files of earlier reports stay where they were stored and are still deleted with their reports; the orphan sweep looks only under `visual-feedback` from now on.

- **An erasure by address no longer takes another address's reports on MySQL.** `visual-feedback:forget` matched `reporter_email` with the column's collation, and MySQL's default collations ignore accents and spelled-out letters as well as case: `forget jose@example.com` also erased the reports of `josé@example.com`, `forget strasse@example.com` those of `straße@example.com`, and both counted them as erased. The command, with `--guests-only` and `--guest-email` alike, now erases a report only when its address equals the requested one up to case. MySQL still ignores case, and PostgreSQL and SQLite still match exactly.

  **Upgrade:** nothing to do. On MySQL, an erasure by address run before this release may have taken reports of an address that differs from the requested one in an accent or a spelled-out letter, and its count included them.

- **The report browser's helpers no longer answer a call from the page.** Livewire lets a client call any public method of a component by name and skip the render, and the render is where the browser checked your gate. Six helpers were public: whether the reports table exists, the categories and modes in it, an attachment's URL on the attachments disk, the attachment list of a report and whether a file can be shown inline. An admin whose access you revoked could keep calling them from a page left open and read their answers. They are private now, and closing the detail pane and clearing the filters check the gate too, as every other action does.

  **Upgrade:** nothing to do. Views you published keep working: Livewire renders a component's view bound to the component, so a published view may still call these helpers. Code of your own that calls one of them on the component has to read the view data `render()` passes instead.

- **A client can no longer fill your log with the widget's tampering warning.** Each request that tried to change a sealed mount prop wrote its own warning line, and one request can carry two hundred widgets with six sealed props each, sent as often as the client likes. The warning is now written at most once a minute per prop, for the whole application, still naming the widget and the prop and never the value.

  **Upgrade:** nothing to do. The line is throttled through your default cache store; while the store cannot be reached, the line comes once per request and prop.

### 🗑️ Removed

- **`Settings::maxFiles()` is gone.** Nothing in the package called it: the attachment count is enforced by `AttachmentPolicy::maxFiles()`, which reads `0` as no attachments at all, where the removed method read it as five.

  **Upgrade:** if you called `Settings::maxFiles()`, call `AttachmentPolicy::maxFiles()` instead, and note that it honors `0`.

### 📚 Documentation

- **The Boost skill speaks only to the application that loads it.** Three of its sentences were addressed to the skill's author, about what to keep out of it. They are gone, and the link to the full reference now opens the skill.

- **The CSP section of the integration contract names three script paths where it said two.** The list names the widget bundle, the capture bundle and the renderer the DOM stage loads at the moment of capture, and the sentence below it said `script-src` needs nothing beyond "the two bundle paths". A reader who followed the sentence left the renderer out and found out only when a reporter pressed capture.

  **Upgrade:** nothing to do, unless your policy lists the widget's scripts by path: add `visual-feedback-renderer.iife.js` if it is missing.

- **The integration contract says that the DOM stage reproduces `filter: blur()`, in Blink and WebKit.** It listed the blur as not measured; the bundled renderer draws it in both engines. A blur is still not a redaction: blurred text can be read back out of an image, and the renderer before this one returned it sharp.

  **Upgrade:** nothing to do.

- **The Packagist page links the security policy.** `composer.json` names it under `support.security`, next to the issues, the source and the documentation, so a reader who found a vulnerability sees where to report it privately.

  **Upgrade:** nothing to do.

- **The migration and the configuration say how wide the reporter's name and email columns are.** The migration's comment said every column carried an explicit width, but `reporter_name` and `reporter_email` take your application's default string length, 255 unless `Schema::defaultStringLength()` lowers it. An application that sets 191 there gets 191-wide columns while the email field accepts 254 characters, and a longer guest address then fails the database write while the reporter is told the report was sent. The migration, the configuration file and the configuration page now name both columns. The migration itself is unchanged.

  **Upgrade:** nothing to do, unless your application calls `Schema::defaultStringLength(191)` and you run the database channel: set `VISUAL_FEEDBACK_FIELD_EMAIL_MAX_LENGTH=191`, or widen `reporter_email` to 254.

## [0.18.1] - 2026-10-02

### Fixed

- **`laravel/ai` and `anthropic-ai/sdk` are no longer listed under `suggest`.** Neither is used by anything the package ships: both serve this repository's own evals, and `laravel/ai` is a development dependency. The suggestions told consumers the opposite on the package page.

- **A per-sender rate limit set to `0` reads as the shipped value in the configuration too.** `VISUAL_FEEDBACK_ABUSE_RATE_LIMIT=0` and `VISUAL_FEEDBACK_ABUSE_GUEST_RATE_LIMIT=0` already fell back to 30 and 5 where the package reads them, as the abuse-protection page says, but the configuration kept the `0` and its comment called it an off switch. Both now hold to a floor of 1 before the value is cast, the comment says what the package does, and the abuse-protection page names both defaults. The instance-wide `global_rate_limit` still reads `0` as off.

  **Upgrade:** nothing to do. Only code of your own that reads `visual-feedback.abuse.rate_limit` or `visual-feedback.abuse.guest_rate_limit` directly sees 30 or 5 instead of 0 for a `0` in the environment.

- **The report browser no longer fails on PostgreSQL over a value the request made up.** Deleting or opening a report with a value that is no uuid, and a `from` or `to` in the URL that names no day, reached the database there and failed the request, because PostgreSQL refuses to compare such values with a `uuid` or timestamp column. The browser now looks up no report for a value that is no uuid and ignores a period bound that is not a `Y-m-d` date, on every database. On MySQL and SQLite such a bound could hide every report instead.

- **The report browser pages reports filed in the same second consistently.** The list is ordered by `created_at` and then by `id`, so a report no longer shows on two pages, or on none, when several share a timestamp.

### Security

- **The widget writes no upload for a submission it already knows it will refuse.** A guest on an installation with `require_authentication`, a sender whose rate limit is spent, and a submission with more files or more bytes than `attachments.max_files` and `attachments.max_total_size` allow had their uploads copied onto the attachments disk and deleted again when the refusal came. A script that passed the honeypot and the time trap could repeat that up to fifty times a request, on S3 a billed PUT and DELETE per file each time. These refusals are now reached before anything is stored. An upload the form refuses is also dropped from the widget, so `max_files` bounds what a submit can store, and the sum of the uploads is checked against `max_total_size` the moment one lands.

  **Upgrade:** nothing to do.

## [0.18.0] - 2026-09-24

### Fixed

- **The widget's `fields` prop reaches the validation.** The prop wins over the configuration, and the widget showed the form it asked for, but the server validated the configured one. A field the prop switched off was still demanded when the configuration required it, so a guest on that page could never send a report and was told to fill in a field that was not on the screen. A field the prop made required was marked as one and accepted empty, and a field the prop switched on where the configuration had it off went into the report without any check. The server now validates the form the widget rendered.

  **Upgrade:** nothing to do. A frontend of your own that calls `SubmitReport` directly can pass the modes it resolved as `fieldModes` on `SubmissionInput`. Without them the configuration decides, as before.

- **A subject set to `required` is marked as required in both view trees.** The server refused an empty subject in that mode, but neither the plain nor the WireKit form said the field was mandatory, so a reporter learned it only from the rejection after sending. The subject input now carries `required` the way the name, email and phone inputs already did.

  **Upgrade:** nothing to do unless you published the widget views. A published copy keeps its own markup: add `@required(in_array('subject', $requiredFields, true))` to the subject input of the plain tree, or `:required="in_array('subject', $requiredFields, true)"` to the one of the WireKit tree.

## [0.17.0] - 2026-09-23

### Changed

- **The WireKit view tree needs WireKit 2.50 or newer.** The report dialog is a WireKit modal, and before 2.50 its panel was not a column: a dialog taller than the screen lost its header and its close button on a small device. From 2.49 the kit also positions the trigger from the same token on both axes, so the package's own inset rule for the trigger is gone. `ui.variant = auto` now serves the WireKit tree from 2.50 on and the plain tree below it, which has neither defect. The plain view tree does not use WireKit and is unaffected.

  **Upgrade:** if you use the WireKit view tree, through `auto`, a forced `wirekit` or a published copy, require `pushery/wirekit` `^2.50`. On an older WireKit, `auto` switches to the plain tree until you do.

### Fixed

- **The time trap measures the open and the submit time on one clock.** The open time came from Carbon and the submit time from the wall clock, so a test of yours that moved Carbon's clock around the widget saw its own submissions rejected as too fast, or waved through. Both now come from Carbon. In production both were the wall clock, so nothing changes there.

## [0.16.0] - 2026-09-23

### Added

- **A request that tries to change a sealed widget property leaves a warning in the log again.** Since 0.15.0 the widget restores its mount props and refuses an unpermitted recipient silently, which ended the 419s that ordinary navigation used to raise and also removed the only trace a real attempt left. It now compares first: a written value that differs from the sealed one, a recipient the host does not permit, or a write to the seal itself logs one warning naming the component and the property, never the value. Navigation sends back the value the page was rendered with and stays silent.

  **Upgrade:** nothing to do. A host that watches its log for tampering sees these warnings under the `visual-feedback:` prefix.

### Changed

- **`pushery/legal-consent-for-laravel` 0.41 is accepted.** The range reached 0.40, so the legal-consent bridge had not been run against the release published on 2026-09-22. It has now: the bridge, its notice and the acknowledgment wording guard pass with 0.41.0 installed. Nothing here calls anything that changed.

  **Upgrade:** nothing to do.

- **The trigger sits in the same corner in both view trees, because the plain tree now reads `ui.position` in the writing direction too.** The plain tree placed the value physically, and the WireKit tree, whose FAB only knows `start` and `end`, placed it logically. On a left-to-right page the two agreed. On a right-to-left page the same configuration put the trigger bottom right in one tree and bottom left in the other, so the corner depended on whether WireKit was installed. Both trees now read the value logically, in the vocabulary WireKit already used: `bottom-end` (the new default), `bottom-start`, `top-end` and `top-start`. The four physical spellings still work and mean their left-to-right corner, so `bottom-right` is `bottom-end`. A value that is none of the eight now puts the button in the default corner, where the plain tree used to leave it with no offset at all.

  **Upgrade:** nothing to do on a left-to-right page, where every spelling keeps its corner. On a right-to-left page served by the plain tree the trigger moves to the mirrored corner, as it already did under the WireKit tree; to keep it where it was, set the other logical corner, for example `bottom-start` for the bottom right. If you published the views, re-publish them with `php artisan vendor:publish --tag=visual-feedback-views --force` (or `--tag=visual-feedback-wirekit`): a copy from an earlier release knows only the physical spellings.

### Fixed

- **A capture under `Permissions-Policy: camera=()` no longer writes a policy violation to the console.** The native stage read its frame through `ImageCapture` where the browser had it, and Chrome ties `ImageCapture` to the `camera` feature even on a screen track, so a host that withholds the camera saw a violation on every capture. The capture itself worked, through the `<video>` path the stage already had. That path is now taken whenever the policy withholds `camera`, and the integration contract says which features the capture uses: `display-capture` only.

  **Upgrade:** re-publish the bundles with `php artisan vendor:publish --tag=visual-feedback-assets --force`. Until you do, the published capture bundle is the earlier one, and the publish check reports it as `stale`.

## [0.15.0] - 2026-09-19

### Added

- **Eighteen ceilings a host hardens with now read the environment, and every one of them is tested before it is trusted.** They were hard-coded, so the only way to move one was `vendor:publish` — and publishing freezes the whole file: every other key in it keeps the default it had that day, including the security defaults a later release tightens. The host who cared enough to lower one upload cap was exactly the host who stopped receiving the others. The new variables are the five field lengths, the metadata value length, the five attachment caps, the screenshot byte cap, the two per-actor rate limits, the time trap, the webhook timeout and the orphan-attachment age; `VISUAL_FEEDBACK_MAIL_SUBJECT_EXCERPT` already existed and joins them in form. Each is validated rather than cast, which is the half with teeth: `(int) 'abc'` is `0`, and for a ceiling zero reads as either *no limit* or *nothing allowed* depending on which one it is — so a typo would have moved the policy silently, and in the loosening direction. An unreadable value now falls back to the shipped ceiling. Where `0` is a real setting it is still accepted, and the two groups are distinguished deliberately: `0` switches a rate limit or the time trap off, while a `0` webhook timeout means *wait forever* to most clients and a `0` orphan age deletes an upload a queue retry is still on its way to use, so those refuse it and keep the shipped value.

  **Upgrade:** nothing to do. With no variable set, every one of the eighteen answers exactly what it answered before — asserted key by key rather than assumed.

### Changed

- **`pushery/legal-consent-for-laravel` 0.33 is accepted.** The range only reached 0.32, so an application on the newer release could not install this package alongside it. Nothing here calls anything that changed; the range simply caught up.

  **Upgrade:** nothing to do.

- **The dev toolchain carries `laravel/mcp` and `laravel/boost`.** They sit in `require-dev`, so nothing a consumer installs, calls or configures changes, and a Renovate rule keeps their constraints following each release. `laravel/ai` was briefly there too and is a `suggest` instead: it is only ever called by a judge-backed eval, this package writes none, and it requires `aws/aws-sdk-php` for a provider nothing here calls — 67 MB and 3512 files in every checkout and every CI lane. Still nothing a consumer installs either way; the entry is corrected rather than followed by a second one, because both movements land in the same unreleased section and a reader should not have to net them out.

### Fixed

- **The widget's mount props travel sealed, so the last four locks are gone and no page load fails for a lock any more.** `availableCategories`, `context`, `fields` and `withScreenshot` were `#[Locked]`, and that attribute throws during hydration — before any method of this package runs, on a widget that lives in the host's layout and therefore survives every `wire:navigate` transition. One consuming application measured **80** of those page errors across three of these names. What a lock was really standing in for is a question about ORIGIN: did this value come from the Blade tag, or from the browser? `mount()` runs once and the tag is never evaluated again, so nothing in Livewire can answer it — unless the answer travels along. It does now: the mount values are encrypted with the application key into one property and the four are restored from it on every request, so a client write is undone rather than refused. Encrypted rather than signed, which also closes the half the lock never covered — a locked value still traveled to the browser in the snapshot, readable by anyone who looked. A copy rather than a fingerprint, deliberately: a digest detects tampering and cannot undo it, the fallback would have to be the configuration, and a client could then tamper on purpose to pull a page onto the wider defaults. The copy is bound to the widget it belongs to, which was **not** true of the first version of this and was found by probing rather than by reading: without that binding a seal is portable between widgets of the same application, so a page offering one category could be handed the seal of a page offering two and accept the wider list — at the validation seam, not merely in the select. There are three cases that fall back to the configuration — a copy that will not open, a copy belonging to another widget, and a copy that does not hold the shape this widget sealed — and in all three it is right: nothing trustworthy is left. The third is a refusal rather than a repair, and that is a correction the coverage floor forced: the first version rebuilt the arrays row by row and skipped what was malformed, which made the skip a line no run could enter, because the mount already filters those rows. Refusing the whole copy is one branch, reachable, and says the stronger thing — a copy that is not what we sealed is not partially used. It still does not throw.

  **Upgrade:** nothing to do. Every per-instance prop keeps its meaning and its precedence, the validation seam still narrows to the categories a page offers, and a page that shaped its form keeps that shape. What changes is only what happens when a browser sends one of those values back: it used to be a 419, and it is now the value the page was mounted with.

- **The widget's `recipient` no longer answers ordinary navigation with a 419, and the address it may name is now declared rather than trusted.** It was `#[Locked]`, and a lock throws during hydration — before any method of this package runs, so nothing can catch it. A consumer measured **52** of those on this one property. But the lock was also the only thing keeping a browser from rewriting the delivery address, so removing it alone would have turned a page load error into an open relay. The permitted set therefore moved into configuration: `mail.to` is always allowed, `mail.allowed_recipients` names any others, and an address that is on neither is answered with `mail.to` — whatever arrives in the snapshot. Checked on the way in and on every request after, so a client can write what it likes and still not move one report — and a host that later narrows the list has the narrowing take effect on the next request, not only on the next mount. The `MailChannel` comment that described the old guarantee is corrected in the same change; a comment asserting a property the code no longer has is worse than none.

  **Upgrade:** nothing to do unless you mount the widget with a `recipient`. If you do, list those addresses under `mail.allowed_recipients` in `config/visual-feedback.php` — `mail.to` itself needs no entry. An undeclared address now fails **at the call site** with a message naming the key, so a page wired to an inbox you never declared says so on the first render instead of quietly delivering somewhere else. Nothing else changes: the per-instance capability is intact, and the address validation at the boundary is unchanged.

- **The widget's `mode` no longer answers ordinary navigation with a 419.** It was `#[Locked]`, and a lock throws during HYDRATION — before any method of this package runs, so nothing can catch it. This widget hangs in the host's layout, so it survives every `wire:navigate` transition and the browser sends the unchanged state back; a consumer measured that in production across three separate locked properties, this one among them. The guarantee the lock stood in for is kept and moved to where it can be checked: the value is narrowed to one of the two shapes this widget renders, on the request it arrives in **and** on the request a client writes it, so every reader — the rendered shape, the screenshot default, the floating-button condition, and the `mode` a submitted report records — meets a value this package chose from its own set. **What a visitor can now do is render their own widget in the other shape and have their own report say so.** That is their page and their record of it; a 419 for everybody navigating past is the worse trade by a distance. **The per-instance override is unaffected** — a host placing two widgets on one page still mixes the shapes, which is why the value is narrowed rather than re-derived from the configuration. A tag written with a shape that does not exist now takes the configured default instead of being stored verbatim, which used to render a widget with no trigger and no form.
- **"Done" closes the WireKit panel again, instead of putting the reporter back in an empty form.** The handler dispatched `wirekit-modal-hide`, an event WireKit has never defined — so the dispatch landed nowhere while the reset beside it ran normally, and the panel that stayed open re-rendered the blank form. It read as a deliberate jump back rather than a dead button, which is why it took a consumer to report it. The event is `wirekit-modal-close`, the name WireKit's own modal component declares. Only the WireKit variant could have this: the plain tree calls `dialog.close()`, a DOM call that cannot fail on a name. A new arm reads the accepted names out of the installed WireKit rather than out of a string written beside the test — one comparing the widget against its own copy of the name would have been just as green over the broken one.
- **The "retake" button under the capture status is no longer flush against the box above it, in either tree.** It was a bare sibling with no class at all, so no rule could reach it; the rule that spaces the other bare buttons listed three classes and its comment said three, and there were four. Both trees were affected — the report came from the WireKit variant, and the plain tree spaces buttons by element and attribute in a way that reached `button[type="submit"]` and not this one. The arm added with it does not take a fourth name: it derives the buttons from the rendered markup — the capture block's button children that follow content — and asks each for a class carrying a vertical margin, in both trees. A fifth one is covered without the list being right.
- **The WireKit trigger follows a host lift again.** WireKit v2.53.0 gave `.wk-fab` a term a page can set to push every floating button clear of something of its own, and this package restates that rule to keep the trigger's two insets equal on older releases. Being two classes against one, and inline in the document, the restatement **wins** — so a host that set the lift moved every floating button except this one, which is the one they were setting it for. The term is carried now, with the kit's own default, so on a release that has no such property the fallback applies and the rendering is byte for byte what it was. **The restatement itself stays**, and deleting it is still the wrong reading: every WireKit from 2.21 to 2.48 needs it, this package's support claim reaches back that far, and a suite resolving the newest allowed release would never have gone red. What was wrong is that a restatement of somebody else's formula stopped growing with it — so there is now an arm that reads the terms out of the **installed** kit's own rule and requires this one to carry all of them, with a control so an unreadable kit cannot pass it by comparing nothing. The next term arrives as a red test rather than as a consumer report.

  **Upgrade:** nothing to do. A page that sets no lift renders exactly as before.

- **A published config no longer hides settings this package adds later.** `vendor:publish` writes every top-level block, and the framework's flat merge then treats each of those blocks as complete — so a key added inside one of them in a later release never reached a host who had published, and read as null with nothing logged. The provider now merges underneath a published file section by section. A list a host narrowed is left exactly as written, including an emptied one: an upload allowlist that quietly regained file types somebody removed would be a worse bug than the one this fixes.

  **Upgrade:** look once at your published `config/visual-feedback.php`, if you have one. Settings added after you published stop reading as null and start reading as whatever this package ships — which is the value you would have got had you published today, and the reason this is a fix. The one case worth a glance is a default that is deliberately strict: it was effectively off for you and is now on. If you relied on that, write it explicitly. A list you narrowed is untouched, including an emptied one, and a cached config still merges nothing at all.

## [0.14.4] - 2026-09-15

### Fixed

- **Under Livewire's CSP build the report measures its metadata again as it is sent, without a script error.** Both forms refreshed the metadata on submit with `$wire.metadata = vfMeta()`. Livewire 4.4.5 bundles Alpine 3.17.3, whose CSP evaluator reads `constructor` off the target of every assignment, and Livewire's `$wire` proxy answers that name as a magic that does not exist: every send threw `el[t] is not a function`, and the report carried the state from when the widget opened. The forms now set the metadata with `$wire.$set('metadata', vfMeta(), false)`, which stores it without a request, exactly as the assignment did, in both builds.

  **Upgrade:** nothing to do. A host that published the views keeps the assignment in its own copies of `livewire/report-widget.blade.php` and `wirekit/livewire/_report-form.blade.php` until it publishes again or makes the same one-line change.

## [0.14.3] - 2026-09-15

### Fixed

- **On a small phone the panel uses the height of the screen, so a failed submit keeps the send button whole.** The panel was capped at 80% of the viewport's height while its width kept a 1rem margin, so a 568-pixel phone left 114 pixels of the screen unused and the form scrolled inside the rest. After an empty submit the failed field, the failure and the send button needed 466 pixels under a system-ui host font against 452 of room, and Send sat partly under the panel's edge; Georgia and Verdana measured the same. Only a narrow serif fitted, and few hosts set one. The panel now keeps the same 1rem margin at the top and bottom as at the sides, which gives it 536 pixels on that phone. From 800 pixels of height up nothing changes, because the 40rem cap decides.

  **Upgrade:** nothing to do. A host that published the views keeps its own copy of `style.blade.php`, and the 80% cap with it, until it publishes again.

## [0.14.2] - 2026-09-15

### Fixed

- **After a failed submit, the send button is in view again, together with the field and the reason.** The failure line renders above the send button, so a reporter who had scrolled down to press Send watched the button slide below the panel's edge while the panel kept its scroll position: 16 of its 44 pixels stayed in view. The panel now scrolls the failed field, the failure and the send button into view together, in both trees. Focus still lands in the field that failed, and when all three do not fit at once, the button and the failure win while the field keeps at least half of itself in view.
- **The inline form in the WireKit tree sits inside the card's padding.** It was placed straight into WireKit's card, whose root is a padding-free frame, so every field started directly inside the card's border. The form now sits in the card's body, which carries the padding.

## [0.14.1] - 2026-09-14

### Fixed

- **The panel's category picker is as tall as every other field, in every engine.** The stylesheet gives each field in the panel a minimum height of 44 pixels, the target size it promises for every control. WebKit draws a native select as a menu-list button and ignores both the padding and the minimum height, so the picker came out 23 pixels tall in WebKit while Blink drew it at 44. The picker now has a fixed height of 44 pixels, the one size WebKit honors on a select, and keeps its native arrow. The report browser's select filters get the same height.

## [0.14.0] - 2026-09-14

### Changed

- **The floating trigger in the WireKit tree shows a message glyph instead of a plus.** A plus reads as "create something", and on a screen with its own New button the trigger looked like one more of them. The trigger now hands WireKit the `message` icon, configurable through `ui.fab_icon`; set `plus` to keep the old glyph. Only an alias WireKit declares is passed on, so a name it does not know, and a WireKit older than 2.27, keep the plus instead of failing. The plain tree's text button is unchanged.

## [0.13.2] - 2026-09-14

### Changed

- **The integration contract says which engine reproduces `filter: grayscale()`.** It claimed, twice and without qualification, that the capture reproduces it. It does in Blink; in WebKit the capture drops the filter and the element comes back in its original color — measured in both engines. The page's point is unchanged and sharper for it: no filter is a way to keep something out of a screenshot, and now the reader can see that the answer moves with the renderer as well as with the property.

### Fixed

- **Every secondary button in the panel is readable, and it no longer depends on which browser you use.** Capture, attach, discard, retake, done and report-another were bare `<button type="button">` elements with no rule of their own, so each rendered in whatever chrome the engine supplies — and that chrome differs. Measured in both: Blink draws a border that clears the 3:1 non-text threshold, WebKit draws `2px outset silver` at **1.82:1**, and in dark mode WebKit kept its light button surface while the label inherited the panel's dark foreground, so the text came back **white on white**. All of them now carry the panel's own tokens, so a host that overrode `--vf-border`, `--vf-bg` or `--vf-fg` gets buttons that match. The close button keeps its own borderless look.

## [0.13.1] - 2026-09-13

### Fixed

- **The widget no longer leaves an unhandled promise rejection when a round trip fails.** Opening the panel books the open time through `markOpened()`, and ending or resetting it calls `resetWidget()`. Neither result is used, and neither rejection was held: when the session had expired, Livewire rejected the call with a 419, and Chromium and WebKit reported an unhandled rejection for every such open, so an application that forwards browser errors received a report that said nothing about a defect. The widget now discards those rejections. Livewire's own handling of the failure, and anything an application registered on it, runs as before.

## [0.13.0] - 2026-09-12

### Added

- **The two abuse switches a host was most likely to want are settable from the environment, and a third one that had no way in at all.** `VISUAL_FEEDBACK_ABUSE_GLOBAL_RATE_LIMIT` and `VISUAL_FEEDBACK_ABUSE_ON_ERROR` reach the instance ceiling and the builtin floor's failure mode; `VISUAL_FEEDBACK_ABUSE_DRIVER_ON_ERROR` reaches the failure mode of the additional driver. Reported from a consuming application that had just been handed the instance ceiling for free **by** not publishing the configuration — and would have had to publish the whole file, and give up that inheritance, to change one word of it. Defaults are unchanged, so an install that sets nothing behaves exactly as before.

The driver key is new configuration rather than a new spelling of an old one, and the reason is structural: `abuse.drivers` is a map keyed by a name you choose, and no environment variable can express a map. `abuse.driver_on_error` is the scalar that answers when the map says nothing about the driver in use. The map still wins wherever it speaks, so a published `'turnstile' => ['on_error' => 'closed']` keeps doing exactly what it did.

The ceiling is read through an integer filter rather than a bare `env()`, and that is load-bearing twice over: `env()` hands back a string, and the accessor takes an `int`, so the naive version would have made the key look settable while doing nothing. `0` still switches the ceiling off, and a value that cannot be read keeps the shipped cap — never `0`, which a plain `(int)` cast would have produced from any typo and which means *unbounded*. Both failure modes are lower-cased and trimmed, because they are compared against an exact word and `CLOSED` in a `.env` is the same instruction typed by the same person.

**Upgrade:** nothing to do.

## [0.12.1] - 2026-09-12

### Fixed

- **A rejected submit no longer says the same sentence twice on the WireKit surface.** An empty message put "your message is still missing" under the message box and again in the danger box at the foot of the form — about 310 px apart on a desktop and 350 on a phone, far enough not to read as one message and near enough to be in view at once, so it reads as two problems and the reporter goes looking for the second one. Reported from a consuming application across both engines and both viewports. The nearer copy is the more useful one, because it sits at the control that has to change, so it keeps the reason; the box now sends the reporter to the marked control instead of repeating it. The box still carries the full reason whenever **no** control was marked — a listener veto, a rate limit and an unattached screenshot all refuse without naming a field, and there it is the only place the reason can be. The plain surface is unchanged and never had the duplicate: it paints no message at the field and points its controls at the shared region with `aria-describedby`.

**Upgrade:** nothing to do. The new line ships in all seven languages, and a published lang file keeps working because the package's own keys stay underneath it. A host that published the WireKit form template carries its own copy of this markup and keeps the duplicate until it re-publishes.

## [0.12.0] - 2026-09-12

### Added

- **A sign-in-only switch — `require_authentication`, off by default.** A host who wanted this had to build it twice and could only get one of the halves right from outside the package: rendering the trigger conditionally is easy and insufficient, because the Livewire component is registered by name and is therefore addressable without the page that draws it. With the switch on, a guest gets no floating button, no trigger and no form, and a submit from a guest session is refused with `RejectionReason::AuthenticationRequired` — an enum case rather than a validation error, so a log can tell "somebody left a field empty" from "somebody submitted to a form they were never shown". It is the strongest cost brake the package can offer, because it removes the anonymous surface rather than bounding it. "Signed in" is answered by the `ResolvesReporter` contract — the same one that decides whose name is on a report — so there is deliberately no second guard-name setting that could disagree with it. The refusal message ships in all seven languages.

- **An additional abuse driver can be told to fail closed.** When a gate registered through `VisualFeedback::extendAbuse()` throws, the submission was allowed through and the failure logged — the right default, because an outage at a challenge provider should not take every feedback form using it offline. It was also the only option, and "the floor is still there" is a weaker reassurance than it sounds for an install where every delivered report is a mail with attachments: the floor is a honeypot, a time trap and five reports per hour per guest IP. `abuse.drivers.<name>.on_error => 'closed'` buys the other trade, refusing submissions while that driver is not answering. It is keyed by the same name `abuse.driver` selects, because a paid challenge provider and a gate that only reads a header are worth very different amounts of downtime. Nothing changes for anyone who sets nothing: every driver, listed or not, defaults to `open`.

- **A ceiling for the whole application — `abuse.global_rate_limit`, 1000 reports per hour, on by default.** The two limits that existed count per subject: per signed-in account and per guest IP. A distributed sender never meets either — a thousand addresses that each stay under the five-per-hour guest limit are a thousand reports an hour between them, and on the mail channel that is a thousand messages with their attachments at a provider billing per message and per byte. This is one bucket with no subject in it, and it bounds what an attack costs rather than what one attacker gets. The order is load-bearing: the instance bucket is counted only for attempts that already passed their own limit, so one address can never spend the application's ceiling on a form it is locked out of. `0` switches it off, unlike the two per-subject limits where `0` reads as the default. It ships switched on because the installs most exposed to a surprise bill are the ones that never read a changelog — including the ones whose published config predates this key, where absent and deliberately-omitted are the same value and the cap therefore still applies.

- **`InstanceRateLimitReached`**, carrying `$limit` and `$windowSeconds`, dispatched once per window on the attempt that reaches the cap — the last one still accepted, so it arrives one report before anything is refused. An `error` line is written at the same moment. Refusals after it stay observable through `ReportRejected`, which is where per-attempt volume belongs; a signal worth wiring to something that wakes a person up is one that does not repeat a thousand times an hour.

- **`RejectionReason::GlobalRateLimited`**, for a refusal by that ceiling. Deliberately not `RateLimited`: one says this sender has had their share, the other says the whole application has, and a host that cannot tell them apart reads the second as ordinary traffic shaping and never learns that legitimate reporters are being turned away.

- **`RejectionReason::GateUnavailable`**, carried by a rejection that happened because an additional driver was failing closed. Kept apart from `ChallengeFailed` because they say opposite things about the reporter — that one means the submission was judged and refused, this one means nobody was there to judge it — and from the outside a burst of either looks like an attack. The `error` log line is written under both modes and now names the configured driver beside the gate class, so the key that decided it can be found.

### Fixed

- **A rejected bot attempt no longer writes files.** The widget stored attachments and the screenshot before the abuse gate ran, so a submission that filled the honeypot or came in inside the time trap still cost up to five uploads and a capture — real, paid PUT requests on a remote disk, before any protection had run. The two floor arms that cost nothing to ask (the honeypot and the time trap, both pure) are now asked first, and a rejection there skips the writes. Only the writes: the pipeline still runs its whole course, so the decoy success screen, the rejection event and the rate-limit accounting are all unchanged.

**Upgrade.** `require_authentication` is off, so nothing changes unless you turn it on — but if you **published the views**, your copies of `fab.blade.php`, `trigger.blade.php` and `scripts.blade.php` still ask the master switch alone and would keep drawing the trigger for a guest after you do. The submit refusal is unaffected; re-publish or diff those three. Read the rest of this if your form is busy. `abuse.global_rate_limit` arrives switched on at 1000 reports per hour across the whole application, and it applies to a config file published before this release too — absent is not distinguishable from deliberately omitted, and defaulting to "no ceiling" would leave exactly the installs this exists for unprotected. A form that really takes more than that should raise the number or set `0`. Listen for `InstanceRateLimitReached` to hear about it from your own application rather than from an invoice. A host that switches a driver to `on_error: 'closed'` should expect `GateUnavailable` rejections during that provider's outages and treat them as an incident rather than as bot traffic.

## [0.11.0] - 2026-09-12

### Added

- **A legend for the required-field star**, above the submit button, in all seven languages. The form marked its required controls and explained the mark nowhere; a red star with no key only works for people who already know the convention.

- **A way to end the reporting flow.** After a successful submit the form offered "send another" and nothing else — closing existed only as the modal header's close control, which is a window gesture rather than a step of the flow, and the inline surface has no header at all. A second button sits beside the first in both trees. Focus stays on "send another", so it remains first and the way out is the next stop for the keyboard.

- **The block holding an unattached capture carries a warning border** while the capture is neither attached nor discarded. The sentence saying so is at the end of the form, and a sentence naming a state without showing which part of the screen it means leaves the reader to search for it. Color is not the only carrier: the sentence is unchanged and the border is added to it.

### Changed

- **Every message in the WireKit tree is drawn by `<x-wirekit::alert>`.** The tree rendered kit components for each input and painted its six messages itself — its own box, border, radius and success glyph, built by hand "from the same token scale" as the kit's alert. A hand copy drifts, and this one had: the success box and the danger box beside it were no longer the same shape. All six now use the component with the intent the message carries, so tint, border, radius, icon and dark mode come from the tokens every other alert in a WireKit application uses. The package's own declarations remain as a zero-specificity `:where()` fallback, because the kit's box is Tailwind utilities that the consuming application compiles — without that fallback a host with no Tailwind build got a refusal with no border at all.

- **A rejected field explains itself where it is marked.** The message lived in one shared region at the end of the form, behind the screenshot block, the dropzone and the attachment hint, so a red border at the top was explained half a dialog lower. Each of the eight controls now hands its text to the kit's `error` prop, which renders it under the field and points the control at its own error node. The hand-written `aria-invalid` and `aria-describedby` are gone with it: the kit emits both, HTML keeps the first of a duplicated attribute, and the hand-written one would have won. The shared region stays for what belongs to no field — a rate limit, the master switch, a listener veto — and focus still falls back to it.

- **The category picker is marked required, in both trees.** It is validated `required` unconditionally while `message` beside it carried the star and it did not, which reads as optional. It is preselected and ships no placeholder, so a reporter cannot submit it empty — the star states the contract rather than warning about a rejection.

- **The screenshot preview is framed like the dropzone beside it** — dashed, rounded, padded — and capped at 240px tall above a 480px viewport. The cap is deliberately not unconditional: on a narrow column, capping the height of a `contain` image pulls its width along, and this preview is where a reporter sees what they are about to send.

- **One spacing step through the form.** Two children that occupy no room, the honeypot and an empty challenge slot, each collected a full step, which put two steps plus the panel's padding between the header and the first field. The screenshot block ran three different steps where every direct child of the form got one.

**Upgrade.** Nothing to do. A consuming application that publishes neither the views nor the stylesheet takes all of this on update. An application that published `resources/views/vendor/visual-feedback` keeps its copy and its old appearance — the message markup changed, so a published WireKit tree should be re-published or diffed against this release.

## [0.10.1] - 2026-09-11

### Fixed

- **A report sent with an empty message inside the abuse floor's window read "thanks" and went nowhere.** The floor answers a too-fast fill, a filled honeypot and a missing open time with the success screen on purpose, so that nothing is learned from a decoy. The one human case that reaches it is a reporter who opens the widget and presses send with nothing typed: they read a confirmation for a report that never left, and the required-field refusal they would have seen a few seconds later never gets its turn. A silent rejection whose payload would fail validation now names the field instead. A COMPLETE submission inside the window still gets the decoy, so the trap keeps every case it was built for — and naming an empty required field tells a sender nothing it does not have: `required` stands in the markup it just read. The rejection event is unchanged and still names the floor's own reason, so an operator's record of what happened does not move.

- **`ui.variant = auto` serves the WireKit tree to a host that installs WireKit from a branch.** The version check compared Composer's pretty version with the 2.21.0 floor, and a branch install reports `dev-develop`, which carries no number and read as older than every release. A host on WireKit's development branch was therefore served the plain tree and its larger stylesheet, and nothing said why. A `dev-*` install now counts as new enough, since a branch head is the newest state of the kit, and an alias such as `2.x-dev` counts when a release on that line could. When `auto` does fall back because the installed WireKit really is older than 2.21.0, it now writes a warning to the application log that names the version it found.

  **Upgrade:** nothing to do. A host that forced `ui.variant = wirekit` to get around this can go back to `auto`.

- **The stylesheet partial no longer prints its reasoning into every page.** The explanations in `style.blade.php` were CSS comments, and a partial that goes out in the `<head>` of every page shipped all of them: a consumer measured 69 % of the rendered sheet as prose on 0.9.1, and one of its sentences reddened that consumer's leak test. They are Blade comments now, which the compiler drops. The reasoning stays in the source, and what reaches the browser is CSS only, in both view trees.

  **Upgrade:** nothing to do. A host that published the views keeps its own copy of `style.blade.php`, comments included, until it publishes again.

- **The stylesheet partial's own header no longer calls it plain-tree only.** It opened with "Plain-tree stylesheet", while the branch at its foot gives the WireKit tree its layout rules, so a host who believed the header left the include out of a WireKit layout and lost the box around a refusal, the row under the screenshot preview and the honeypot's concealment, without anything turning red. The header and the installation guide now say the include belongs in the layout with either tree.

  **Upgrade:** if your WireKit layout has no `@include('visual-feedback::style')`, add it.

- **The report browser has a first heading.** The browser renders into the host's own layout, which brings no `h1` because every page carries its own, so a screen reader navigating by heading found no topic for the page. Both view trees now open with one `h1`, translated in all seven languages as `visual-feedback::browser.title`.

  **Upgrade:** nothing to do, unless you published the browser views: then publish them again or add the heading to your copy.

## [0.10.0] - 2026-09-10

### Changed

- The `suggest` note for `pushery/matomo-analytics-for-laravel` said 0.17 is "the oldest minor a
  test run here has actually covered". No run had covered it when that was written. One has now
  (2026-09-10, at the floor and under a full lowest resolution), and the note says so — a
  plausible claim nobody has checked is worse than an absent one.

- The comment at the head of the stylesheet said the WireKit tree gets "nothing at all". That was
  true when it was written and stopped being true when the tree's own branch was added; it is
  ~185 lines. Corrected, with the line count named so the next reader can check rather than
  believe.

### Fixed

- **A layout that forgot the stylesheet shipped the widget unstyled, and nothing anywhere said so.**
  Measured on 2026-09-10 across the applications embedding this widget: 6 of 11 carried the widget
  and `<x-visual-feedback::scripts />` but not `@include('visual-feedback::style')`. No positioning
  for the floating panel, no dialog styling, and no concealment rule for the honeypot, which lives
  in that sheet. The widget rendered, opened and sent — it just looked like nothing else on the
  page. Nothing was red in any of the six.

  `<x-visual-feedback::scripts />` now emits the stylesheet when the layout has not already, and
  logs a warning naming the line to add. Both halves matter: the self-heal alone would make the
  missing line permanent by making it harmless, which trades a visible defect for an invisible one.

  **The self-heal is not a second way to install the widget.** Keep writing the include in your
  `<head>`. The tag renders before `</body>`, so a layout relying on the fallback gets a brief
  unstyled frame — worse than the include, and enormously better than never. A layout that
  includes the sheet *below* the tag gets it twice; the rules are identical, so the duplicate is
  inert.

  It is emitted from a package template deliberately. The file the missing line belongs in is your
  own layout, which no upgrade touches — without this, every affected application would have had
  to be edited by hand, one at a time, after somebody counted them.

## [0.9.3] - 2026-09-10

### Fixed

- **A success message now takes the same shape as the failure beside it, in both view trees.** The error alert carried a margin, padding, a border, a reading-edge stripe and a radius; the success line carried color and weight and nothing else. A success and a failure are the same class of statement -- the state changed, look here -- so on the screen that made "screenshot attached" read as a marginal note while the failure read as an alarm. Reported from a consuming application that renders the WireKit tree, and both trees were affected. Each success box takes its values from the alert beside it, out of that tree's own scale, rather than approximating them: two shapes meant to match have to be edited together. Neither gets a background tint, for the reason the alert already states -- the success tone is a *text* tone proven at AA against the surface, and a filled box needs a second, paler tone per scheme.
- **The subject field says it is optional, in all seven locales.** It carries no `required` marker while four other fields do, so a reporter who has just filled four mandatory fields reads the fifth as the fifth mandatory field. The wording per locale is taken from `phone_label` in the same file -- already optional, already translated -- rather than translated afresh.
- **An optional marker no longer appears inside the validation messages about that field.** Attribute names are built from the widget's labels, so a label reading "Subject (optional)" produced "Subject (optional) may not be longer than 20 characters." Beside the input the note is exactly right; inside a message that is already about one field it says nothing. This was latent before this release -- `phone_label` has carried the marker for longer, and no rule on that field produces a message in the tested paths. The marker is stripped at the attribute boundary by matching a trailing parenthetical, so it holds in all seven locales without naming *facultatif*, *opzionale* and *optioneel* one by one, and a label whose name genuinely contains brackets survives untouched.
- **Upgrade:** nothing to do. If you override the widget's success styling in your own stylesheet, check it once against the new rules -- the class names are unchanged, and the box is painted from the same shown-state class the alert already used.

## [0.9.2] - 2026-09-09

### Fixed

- `WebhooksPlatform::isInstalled()` checked only that the package's class exists, which says nothing about whether the facade resolves -- that additionally needs the provider to have registered `WebhookManager`. It gates the platform path inside a queue job, so the throw marked the receipt FAILED while the built-in signed sender sat right underneath as a fallback an honest `false` would have used. It now checks the bindings too.
- The CSP section of the integration contract listed two of the three shipped bundles. The missing one is the renderer, which the DOM stage loads at the moment of capture, so everything looked correct until a reporter had already pressed the button -- and on iOS there is no second path.
- The `challenge_view` example omitted its `abuse` level. A missing key falls back to the shipped default without an error, so the decoy success screen the page promises would not have appeared.
- Two pages said there is deliberately no admin UI while the report browser documents one. Both re-scoped rather than deleted: nothing is installed and no console ships, and the browser is the opt-in exception that stays unreachable until routed and gated.

## [0.9.1] - 2026-09-09

### Fixed

- **Error messages are in a red box now, in both view trees.** They rendered as ordinary body text: the plain tree tinted them and drew no box, the WireKit tree did neither — so "something went wrong, please try again" sat in the same color and weight as "up to 5 files, 5 MB each" a couple of lines above it. A reporter scanning the form read the refusal as more advice. Every one of the four alert regions per tree is painted, not just the one at the bottom.
- **The form has vertical rhythm between its field groups in the WireKit tree.** It had none at all, so each label sat flush against the field above it and read as that field's caption rather than the next one's. This is why the reported symptom was about grouping rather than tightness.
- **The capture block no longer sits flush against the message field in the plain tree**, and the privacy link no longer has the submit button overlapping it in the WireKit tree. The first had no rule because that tree's rhythm hangs on labels and the block opens with a button; the second because the link is an inline box, which takes no vertical margin, so an `inline-flex` button beside it stayed on the same line.
- **The "you captured a screenshot but have not attached it" refusal disappears when you discard the capture.** Discarding cleared the pending flag; the refusal that flag had caused was cleared by nothing, so pressing Send, reading the message and then pressing Discard left an instruction to resolve something already resolved. Only that refusal is cleared — an unrelated one on screen stays.
- **The floating trigger rests in the corner instead of against one edge.** Its two offsets came from different spacing tokens in the design system, 16px to the side and 12px to the bottom.
- **An analytics outage can no longer refuse a report.** The optional Matomo bridge asked whether the facade class exists, which is true from the moment Composer autoloads it, and not whether it can resolve — which additionally needs the package's service provider to have registered its interface. An application that installs the package and skips that provider therefore had a bridge that reported itself available and then threw, inside the submit path, taking the report with it. A lost event costs nothing; a lost report is the one thing this package exists to prevent.
- **Upgrade:** nothing to do. If you override `.visual-feedback-error` or any of the widget's spacing in your own stylesheet, check it against the new rules once — the class names are unchanged and the new box is painted from `.visual-feedback-alert--shown`.

## [0.9.0] - 2026-09-08

### Added

- **Every form field now answers one question with one word.** `fields.<field>.mode` is `off`, `optional` or `required` — one vocabulary, one place. Until now the same question was split in two and half of it was missing: `fields.*.enabled` decided whether the subject and phone fields appeared, `guests.require_*` decided whether name and email were mandatory, and nothing at all decided whether those two appeared. The views rendered them for every guest unconditionally, so a host who wanted the email box gone had no key to set.
- Each field has its own environment variable — `VISUAL_FEEDBACK_FIELD_SUBJECT_MODE`, `_NAME_MODE`, `_EMAIL_MODE`, `_PHONE_MODE` — and one page can differ from the rest without touching the environment: `<livewire:visual-feedback.report-widget :fields="['email' => 'required', 'subject' => 'off']" />`.
- **A field set to `off` is dropped, not merely hidden.** Livewire properties are writable from the browser, so a crafted request could otherwise set an address on a form that never rendered the box. The off state belongs to the submission, not to the markup. A field set to `required` is marked as such in the markup, in both view trees, so the form says what it wants before it refuses.
- `message` deliberately has no mode. A feedback form without a message is not a feedback form, and a switch nobody may turn is a lie in the configuration file.
- **Upgrade:** nothing to do. The four older variables — `VISUAL_FEEDBACK_FIELD_SUBJECT`, `VISUAL_FEEDBACK_FIELD_PHONE`, `VISUAL_FEEDBACK_GUEST_REQUIRE_NAME`, `VISUAL_FEEDBACK_GUEST_REQUIRE_EMAIL` — still work, and so does a `config/visual-feedback.php` you published before this release. Prefer `mode` in anything new; the configuration page maps each old name to its replacement.

### Changed

- **A report with no subject now says what it is about.** The subject field is optional by design, so a report arriving without one is the ordinary case — and the mail then fell back to the bare category label, which makes an inbox of twenty reports read as "Bug / Bug / Feature / Bug". Every line identical, none of them telling you which to open. The subject line is now the category plus the first words of the message, cut on characters rather than bytes and moved back to a word boundary where one is close.
- `VISUAL_FEEDBACK_MAIL_SUBJECT_EXCERPT` sets how much of the message goes in. It defaults to 60 characters, which is measured rather than picked: the longest category label this package ships is 16, the separator costs 3, so the whole line stays at or under 79 — inside what a mail client shows in a list view. Set it to `0` for the old behavior, the category alone.
- **`ext-intl` is no longer required.** It was in the manifest from the first commit and the shipped code never called a single intl function — not directly, not through a dependency, and not through Laravel's `Number` helper, which this package explicitly declines to use. Composer refuses to install on a PHP without an extension it is asked for, and `intl` is absent from plenty of ordinary images, so the requirement excluded hosts and bought nothing.
- **Upgrade:** nothing to do, and one thing you may now undo — if you installed `intl` only for this package, it is no longer needed on its account.

### Fixed

- The documentation page for configuration now carries a block you can paste into `.env` whole, with every variable commented at its own default and grouped by the job rather than alphabetically, plus recipes for the things people actually ask: send reports elsewhere, name the sender, insist on an email address, ask for nothing but the report, read rendered mail in the log while developing.
- The bundled Boost skill went from naming three of the environment variables to twenty. Boost reads that file inside your application, so it is where an assistant answers configuration questions about this package — and it covered a fraction of the surface.

## [0.8.0] - 2026-09-08

### Added

- **A bundle that did not load now says so in the console.** It is the one failure this package produces that is completely silent: under Alpine's CSP build an unregistered `x-data` is an empty scope rather than a ReferenceError, so the markup renders server-side, the panel is drawn, and every control on it does nothing. A consuming application spent four hours on it and removed the widget before it was understood.
- Each bundle checks the OTHER one's island, because the one that is still running is the one that can speak. The check is gated on Alpine having actually walked the island, which is what makes it free of false alarms rather than merely unlikely to raise one: both bundles register on `alpine:init`, which fires before the walk, so an island that carries the marker and no component was never going to get one.
- **What it does not cover, stated rather than implied:** if both bundles are dropped, no code of this package runs and nothing in the browser can report it. The server side covers that — `PublishedBundle::warnIfUnusable()` logs an error when `public/vendor/visual-feedback/` is empty, ungated by `app.debug` — but only for a locally served copy. The gap this closes is the one the server cannot see at all: a configured assets base URL where one file is reachable and the other is not, or an integrity digest that matches one and not the other.
- **Upgrade:** nothing to do. If you serve the bundles from your own origin or a CDN, a console error naming the file is now what you get instead of a widget that renders and ignores you.

### Changed

- **`pushery/legal-consent-for-laravel` reaches 0.25.** The constraint listed every minor up to 0.24, so 0.25 was installable by nobody using this package — which is what a per-minor list costs in a 0.x dependency: it locks a consumer out by omission rather than by decision. Nothing here needed changing for it; the bridge reads the acceptance fingerprint and the tenant off the returned document, and both have been there since 0.7.

### Fixed

- **The report mail names its sender again.** `mail.from.name` shipped with no default, so a host who never set the variable — the normal case, because nothing pointed at it — got a From header carrying the bare address. It reads like an unattended relay rather than like the product somebody just gave feedback on, and it was *worse* than the framework value it overrides: `config/mail.php` ships `MAIL_FROM_NAME` and nearly every application sets it. It falls back to `APP_NAME` now, the way Laravel's own mail config does.
- **Four WireKit buttons in the report browser were passing a prop that does not exist.** `variant="ghost"` where the prop is `surface`, and one `variant="danger"` where it is `intent`. WireKit's strict validation logs and renders anyway, so the buttons appeared with the default surface and every render wrote a warning into the consuming application's log — a consumer found them in *their* log, through a checker meant to measure their own integration.
- All four are corrected, not the three that were reported: the fourth needed a different prop from the other three, so replacing the reported string everywhere would have left one button wrong and still writing to your log.
- **Upgrade:** nothing to do. Set `VISUAL_FEEDBACK_MAIL_FROM_NAME` if you want a sender name other than your application's.
- **`loading="lazy"` is off the screenshot preview, in both view trees — for real this time.** The comment directly above the element said the attribute was gone, and it was still three lines below it, through two releases. A consumer holding a published copy of that view kept the whole copy for exactly that one attribute.
- It is the broken-image finding one page later rather than a small waste. A lazy image inside a `display:none` parent is never requested, so `naturalWidth` stays 0 and every browser checker reads it as broken. The `x-if` in 0.7.0 fixed the case *before* the first capture; it could not fix the case *after* attaching, because `x-if` switches on the preview URL while the container switches on the capture status — and attaching sets the status without clearing the URL.
- Only the preview lost the attribute. The report browser still loads its attachments lazily on purpose: those images sit in a scrollable list on a page you opened deliberately, which is the case the attribute was designed for.
- **Upgrade:** if you published the widget view to strip that attribute yourself, the published copy can go.
- **A widget in your layout no longer answers ordinary navigation with a 419.** The time-trap anchor was a `#[Locked]` public property, and a locked property throws during **hydration** — before any method of the component runs, so nothing in a consuming application can catch it. Livewire's own `wire:navigate` machinery sends the unchanged value back, so a widget that survives navigation tripped it on every transition: measured in production at 40 events in 30 days, 16 of them inside 20 seconds from a single browser walking the site.
- **The anchor is held on the server now, and that is a tightening rather than a relaxation.** The lock only ever stopped the *write*; the value still traveled to the browser in the snapshot, readable by anyone who looked. There is no property any more — nothing to read, nothing to write, nothing for hydration to reject — and the time trap works exactly as before: a form filled in faster than a person could is still refused, and an ordinary one still goes through.
- It lives in the session rather than the cache on purpose: on the `array` cache driver the stamp would be lost between the request that opens the form and the one that submits it, and a missing stamp is *refused* while the trap is armed — a failure that would fall on legitimate reporters and look exactly like the abuse it exists to stop.
- A side effect worth having: an **inline** widget's markup is byte-stable now too. The stamp is no longer in the snapshot, so nothing downstream that keys on the response body — a full-page cache, an ETag, a CDN — sees a page that changes every second. Only the modal was stable before.
- **Upgrade:** nothing to do, unless you read `$openedAt` off the component yourself — it is gone. `markOpened()` is unchanged and is still the way to simulate opening the form in a test. A browser tab left open across the deployment holds a snapshot that still names the property and will get one error on its next Livewire request; a reload clears it.
- **The two sentences that report success now look like success.** "Screenshot attached" and the thank-you after a submit rendered as ordinary body text — the thank-you in a bare `<p>`, the capture line under `.visual-feedback-capture-status`, a class that carried no rule in either tree, directly beneath the native-capture hint it was indistinguishable from. Both now carry a success tone and a check mark, in both view trees.
- The tone is measured rather than picked: 5.02:1 on the light surface and 8.42:1 on the dark one, so both clear the 4.5:1 AA floor for body text, and a test re-derives those numbers from the stylesheet instead of quoting them. The WireKit tree takes the kit's own `--color-wk-success-text`.
- **The color is deliberately not the only carrier** (WCAG 1.4.1): green alone says "success" to everyone except the readers who need a confirmation most. The check mark beside it is `aria-hidden`, because the sentence already says it and both of these sit in a live region.
- The two *progress* lines — "Capturing…" and "Uploading…" — stay muted on purpose and have their own arm. Tinting those too would make the color mean "something is happening", and then it reports success nowhere.
- **Upgrade:** nothing to do. A host who published the views and wants a different green overrides `--vf-success` (plain tree) or `--color-wk-success-text` (WireKit tree).
- **The WireKit view tree gets its layout back.** It emits the same `visual-feedback-*` class names as the plain tree, and the plain stylesheet — where those rules live — withholds itself for that tree entirely. So `.visual-feedback-preview-actions` lost `display: flex` along with its gap and the Attach / Discard / Retake row rendered with no space between the buttons at all, the screenshot button clung to the attachments field, Send clung to the file-limit hint, and "Send another" clung to the thank-you line. A consumer photographed four such places.
- `@include('visual-feedback::style')` now renders a small **layout-only** block for the WireKit tree instead of nothing. Every value is a WireKit token with the plain tree's own number as a fallback, and there is no `--vf-*` palette in it — colors are what had to stay out, and "no stylesheet at all" was the implementation of that rather than the rule.
- Three controls that were bare siblings of a paragraph or a link — the capture button, the submit button and "send another" — carry a class in both trees now. There was previously not even a selector a host could have hung their own rule on.
- **The honeypot's concealment rule reaches the WireKit tree, which closes a documented hole.** Both trees hide that field two ways, and a policy forbidding style **attributes** (`style-src-attr 'none'`, which any `style-src` without an attribute clause implies) drops the inline one. On the WireKit tree there was nothing behind it, and the integration contract told the host to write the rule themselves. A visible honeypot is filled in by real people, and a honeypot hit is answered with the success screen on purpose — so their report was thanked for and discarded.
- **Upgrade:** keep `@include('visual-feedback::style')` in your layout. On the WireKit tree it used to render nothing, so removing it looked free; it is not any more. If you wrote the honeypot rule by hand on that advice, it is now redundant rather than wrong.
- **A screenshot the reporter captured but did not attach is no longer thrown away on Send.** The capture lives only in their browser until Attach uploads it, so pressing Send from the preview filed the report without it — no hint, no error, and "Thanks — your feedback was sent." afterwards. Somebody takes a screenshot because words were not enough, and that was the part that disappeared. Send is now refused while a capture is waiting, the message names the two ways out, and focus moves to the Attach button.
- Deliberately not an auto-attach: Discard exists because a capture is sometimes meant not to be sent, and choosing for the reporter overrides exactly that intent.
- **Upgrade:** nothing to do. If you drive the capture component yourself rather than through the shipped widget, it gained an `onPending` seam beside `onStage` — the default implementation sets the component's `screenshotPending` property, and a custom integration that never calls it simply keeps the old behavior.
- **A report is no longer reported as delivered by a mailer that cannot deliver.** `MAIL_MAILER=log`, `array` and `null` all let `Mailer::send()` succeed while the message goes nowhere — that is their correct behavior — so a report walked the entire happy path: no exception, no retry, no failed job, a `delivered` receipt, a `ReportDelivered` event, its attachments released, and "Thanks — your feedback was sent." on screen. From the outside a swallowed delivery was indistinguishable from a real one at every single seam. It happened in production, to a host that had configured nothing: Laravel's own default is `env('MAIL_MAILER', 'log')`.
- The mail channel now reports itself unavailable for those, resolving `failover` and `roundrobin` into their members first — a chain that ends on `log` works only for as long as the real transport has a good day, and reports success from the moment it does not. An unknown or unconfigured mailer is deliberately **not** refused: Laravel throws for it, the job retries and the receipt settles `failed`, which is a trail rather than a silence.
- **A submission nothing was asked to carry no longer shows the reporter a success screen.** `SubmissionResult` can now tell "handed to at least one channel" from "accepted and dropped", and the widget follows it. The decoy success a honeypot hit renders is unchanged and is the opposite pairing — accepted `false`, success `true` — so the two cannot drift into each other.
- **The `log` transport is named as a privacy question, not just a debugging convenience.** It writes the whole message into your log — the reporter's free text, their address in `Reply-To`, the screenshot as base64 — and onward into every error tracker the log stack feeds. One measured report was 117 kB of plaintext.
- **Upgrade — two things to check, and the second one may turn a test red.**
  1. If `MAIL_MAILER` is unset or set to `log`, `array` or `null` in an environment that is meant to deliver, the mail channel stops there and says so in the log. Set a real transport, or set `VISUAL_FEEDBACK_MAIL_REQUIRE_DELIVERABLE_TRANSPORT=false` to keep sending through it on purpose. The check is never applied while your application runs its tests, where `array` is the correct answer.
  2. A test that submits a report and asserts the success state now needs a delivery channel that is enabled **and** available — a `mail.to`, or the database or webhook channel switched on. Without one the widget reports a failure, which is the point of the change. Twenty-two arms of this package's own suite were in exactly that state and were passing for a reason that had stopped being true.
- **The cache-busting token on the script tags names the bytes being served, not the installed package.** It was read from `Composer\InstalledVersions`, which answers about `vendor/`, and a consuming application reported `?id=v0.4.1` on a page where v0.5.0 was installed. However a host gets there, the shape of the mistake is the point: reconciling `vendor/` with `public/` is the entire job of the republish this token exists to force, so a token that describes one while the browser fetches the other cannot do it. A hash of the file cannot disagree with the file.
- It also closes a case the version never covered: a re-publish that changes the bundle without a version bump left the URL standing, so a browser kept the old copy.
- The package version is still the fallback where there is no local file to hash — a configured assets base URL, or an install that never published — because neither can be answered by hashing and moving the URL there would be noise. The decision moved out of the Blade template into `PublishedBundle`, where it can be tested.
- **Upgrade:** nothing to do. Every bundle URL changes once on the release, which is a single cache miss and exactly what the token is for.

## [0.7.0] - 2026-09-06

### Fixed

- **Every boolean setting now understands `off`, `no`, `on` and `yes`.** `env()` converts exactly four spellings — `true`, `false`, `empty`, `null` — and hands back everything else as a string, and a non-empty string is truthy. So `VISUAL_FEEDBACK_ENABLED=off` read as **on**, and the same held for the channel switches, the field toggles and the guest requirements: eleven keys in all. Nothing threw and nothing logged; from the outside it looked like the package ignored the setting.
- One of those eleven carried a `(bool)` cast, which was no safer than the ten without it — `(bool) 'off'` is `true`. A cast confirms the non-empty string rather than converting it, and it reads like a safeguard, which is the part that costs.
- An unreadable value now falls back to what the shipped config declares rather than to `false`, so a typo no longer switches a feature off. An empty value (`KEY=`) and a literal `KEY=null` still read as `false`, which is what Laravel does with any env value.
- **Upgrade:** check your `.env` for any of the eleven `VISUAL_FEEDBACK_*` booleans set to something other than `true` or `false`. A key you meant to switch off with `off` or `no` was on until now and will be off after this release — the correction may look like a behavior change on the day you upgrade.
- **The screenshot preview no longer sits in the document before there is a screenshot.** It was hidden with `x-show`, which sets `display:none` and leaves the element in the DOM, so every page carrying the widget held an `<img>` with an empty `src`. An empty `src` resolves against the page URL, so the browser fetched the HTML document as an image and discarded it — a request per page view, an entry in every accessibility tree, and a broken image for anything that checks. One consuming application's browser suite went red on 54 pages from this single element. The preview is rendered by `x-if` now, and exists exactly when it has a source.
- **Upgrade:** nothing to do. If you published the widget view and carried that markup into your own copy, the same two lines are worth taking across.
- **Subresource Integrity now covers the renderer bundle too, which is the largest of the three.** `VISUAL_FEEDBACK_UI_ASSETS_INTEGRITY=true` put a digest on the two `<script>` tags a page renders. The third file, `visual-feedback-renderer.iife.js`, is not loaded by a tag at all — the capture bundle appends it at capture time, from the same base URL — so it arrived from your CDN unverified while the two small ones were checked.
- Not a regression, and the distinction is worth having: integrity was introduced in 0.6.0, the same release that made the renderer its own file, so it shipped covering two files of three rather than losing coverage it once had. Two correct changes in one release whose interaction nobody saw.
- **The bundled Boost skill and the configuration page counted two shipped JavaScript files where there are three.** The skill's CSP advice mattered most: a `script-src` that lists paths rather than a directory needs all three names, and a consumer who listed two got a capture button that works right up to the moment somebody uses it. Both places now name the files. The sentence about the two `<script>` **tags** is unchanged and was never wrong — files are three, tags are two.
- **The privacy page now lists every field the widget collects.** All seventeen, with what each one is and where it comes from, because you need that list to write your own privacy notice and reading the config file to reconstruct it was work this documentation should have saved you. It also says plainly that the fields are jointly identifying, and which knob narrows them.
- **Upgrade:** nothing to do. If you serve the bundles from a foreign origin with integrity switched on, that origin now has to allow CORS for the renderer as well — it is fetched with `crossorigin="anonymous"`, which a digest requires. Serving from your own `public/` is unaffected either way.

### Security

- **The referrer is cut to its origin in the browser, before it is sent.** 0.6.0 took `referrer` out of the shipped `metadata.collect` allowlist, so the server drops it and it never reaches a report, a mail or the queue. It was still transmitted, though, and "discarded server-side" describes the database rather than the way there — Telescope records request payloads by default, and so do many APM agents. Under Laravel's default `Referrer-Policy` a same-origin navigation hands over the full path, which is why this one field can carry a working password-reset or magic-link token.
- Deleting it in the browser would have been the smaller change and the worse one: the design here is that the client sends and the server allowlist decides, so a host who adds `referrer` to their own `collect` list is meant to receive it. Truncating keeps the question a bug report actually asks — which *site* the person came from — and drops the part that can carry someone else's secret.
- **Upgrade:** nothing to do unless you opted `referrer` into `metadata.collect` yourself, in which case you now receive scheme and host instead of the full URL.

## [0.6.0] - 2026-09-05

### Added

- **Optional Subresource Integrity on the two script tags**, for the case where you serve the
  bundles from an origin this application does not own.

  `VISUAL_FEEDBACK_UI_ASSETS_INTEGRITY=true` adds a `sha384` digest and
  `crossorigin="anonymous"`. The digest is taken from the bundles inside the installed package,
  which is the whole point: it is the value a divergence is measured against, so taking it from
  the copy under suspicion would prove nothing. It does nothing while the bundles come from your
  own `public/` — those are same-origin already.

  **Off by default, and that is the careful answer rather than the lazy one.** Turning it on is a
  statement that the origin mirrors this release's bundles byte for byte. A CDN that re-minifies,
  or that still carries the previous version, fails the check — the browser drops the script, and
  a widget whose bundle never loaded renders perfectly and does nothing. Nobody should acquire
  that by upgrading.

  **Upgrade:** nothing to do.

- **`ReportRejected` now says WHICH of the three refusals fired.** They all report
  `RejectionReason::Honeypot`, and one of them is not a bot.

  A filled honeypot, a fill faster than a human manages, and a submission that carries no form-open
  time at all are three different situations reported under one name. The third is a broken
  integration rather than traffic: an adapter that never stamps the open time turns every
  submission into a decoy success, silently, while the only signal you receive looks like bot
  volume.

  The event's `detail` now carries `honeypot`, `too_fast` or `open_time_missing`. The enum is
  unchanged — it is small on purpose, and adding a case to it would be an API change.

  **Upgrade:** nothing to do. A listener that ignores `detail` behaves exactly as before. If you
  alert on rejection volume, `open_time_missing` is the value worth paging on.

### Changed

- **The DOM renderer is fetched when a screenshot is taken, not when the page loads.** The
  always-loaded capture bundle goes from **263 KB to 16 KB**.

  html2canvas-pro is ~246 KB of what that bundle weighed, and it is reached only when a reporter
  opens the widget, chooses a screenshot, **and** the browser's native Screen Capture API is
  unavailable or declined — the fallback path of a fallback path. Every visitor was parsing it on
  every page. A consuming application measured the widget roughly doubling their landing page's
  same-origin JavaScript.

  The ESM build has always code-split this dependency. The classic `<script>` build could not —
  esbuild does not split a classic script — so it is now a **third file**,
  `visual-feedback-renderer.iife.js`, appended by the capture loader at the moment it is needed.

  **Upgrade:** re-publish the assets (`php artisan vendor:publish --tag=visual-feedback-assets
  --force`), which you do after every upgrade anyway. If you serve the bundles yourself from
  `ui.assets`, upload the new file too — its URL is derived from the script that loads it, so it
  has to sit beside `visual-feedback.iife.js`. A `script-src 'self'` policy needs no change; a
  policy that enumerates exact script paths needs the new one added.

### Removed

- **`window.VisualFeedback.version` is gone.** It said `0.1.0` while the package shipped 0.5.5.

  The constant had been in the entry module from the very first build, nothing in the package read
  it, and no page documents it. It also cannot be made true: a Composer package carries no version
  of its own — Packagist derives one from the tag — and injecting a number at build time would make
  `dist/` differ between a development tree and a tagged one, which the reproducible-bundle check
  refuses by construction.

  **Upgrade:** if you read that property, take the version from the script tag's `?id=` instead. It
  is resolved at request time from the installed package, and it is the number that is true.

### Fixed

- **Four locales called the same thing by two different names.** A Spanish reporter sent an
  `informe` and found it listed as a `reporte`.

  The widget and the report browser are one surface to the person using them: somebody submits a
  thing and then looks for it in a list. `es`, `it`, `nl` and `pt` used one word in the widget and
  another in the browser — `informe`/`reporte`, `segnalazione`/`report`, `rapport`/`report`,
  `relatório`/`report`. Every one of those translations was correct on its own, which is why key
  parity could not see it: the two files have different keys, and nothing compared their words.

  Each browser file now uses the word its own widget file already used. `de` keeps `Report` in
  both, which is a decision rather than drift — a real loanword, and the locale rules exempt those
  by name.

  **Upgrade:** nothing to do, unless you have published the translations into your own
  application, in which case re-publish or apply the same wording.

- **The guest rate limit now counts an IPv6 visitor by their /64, not by the address they picked
  for that request.** On IPv6 the limit had no effect at all.

  A residential IPv6 assignment is at least a /64 — 2^64 addresses the same person may use — and
  changing the interface identifier between requests takes one `ip addr add`. No proxy, no botnet,
  no cooperation from anyone. Every request therefore landed in its own bucket, and five per hour
  became unlimited. Measured: `2001:db8:1:2::1`, `::2` and `::ffff:ffff:ffff:ffff` produced three
  unrelated cache keys while sharing one network.

  /64 is the boundary the internet hands out, which is why it is the one used. Folding further
  would put unrelated customers of one provider in a shared bucket. **IPv4 is unchanged** — a /24
  there is a neighborhood, not a household.

  A malformed or absent address keeps its previous behavior and shares the `unknown` bucket: an
  adapter that cannot say who is calling gets the strictest treatment available, not an exemption.

  **Upgrade:** nothing to do. If you count on per-address buckets for IPv6 visitors — a lab, a
  test harness that rotates addresses within one /64 — raise `guest_rate_limit`, because those
  requests now share a bucket.

### Security

- **`referrer` no longer ships in the collected metadata, and a referrer that is collected keeps
  only its origin.** It could carry a working password-reset link into a report.

  Under `Referrer-Policy: strict-origin-when-cross-origin` — Laravel's default, and what a careful
  application sets — a browser sends the **full URL including the path** on a **same-origin**
  navigation. The "strict-origin" half governs cross-origin requests only.

  A Laravel application routinely has routes whose path is itself the credential:
  `reset-password/{token}`, `email/verify/{id}/{hash}`, a magic link, a team invitation. The page
  somebody lands on after one of those carries the widget — for a password reset that is the
  ordinary path — so a report filed there wrote a working link into its metadata, out by mail,
  through a queue, and possibly into a shared inbox.

  Checking whether those routes render the widget is the wrong check and it passes: the leak is
  not the page reported **from**, it is the one before it.

  Two changes, because the second is what holds when somebody undoes the first. The key is out of
  the shipped `metadata.collect` list, and `MetadataSanitizer` now reduces a `referrer` to its
  scheme, host and port whatever the list says. `url` is untouched — that one is the report's
  subject, the reporter chose to file from there, and its path is the diagnosis.

  **Upgrade:** nothing to do, and check nothing. If you had added `referrer` to `metadata.collect`
  yourself it keeps working and now records the origin only. Reports already stored are not
  rewritten; if your application has token-bearing routes, that stored metadata is worth a look.

  Reported from a consuming application during a 0.5.5 rollout.

## [0.5.5] - 2026-09-05

### Changed

- **The documentation names the field length caps, and links the page it had been hiding.** A
  reader can now find both from where they start.

  The three caps — `subject` 150 characters, `message` 50 000, `phone` 32 — were documented only
  in the config file's own comments, which you read after publishing it. They are the bounds a
  reporter runs into, so they belong on the configuration page as well; the counting is in code
  points rather than bytes, which is what makes `message` at 50 000 admit roughly 200 KB of UTF-8.

  And the report browser had a documentation page that neither the README nor the portal's
  landing page linked to. It has shipped since 0.5.0 and was findable only by noticing it in the
  sidebar — so the question it answers, whether you can read your feedback back without building
  a console, went unanswered for anyone who did not go looking.

  No behavior changed in this release. It exists because the documentation site publishes from a
  release rather than from the development branch, so a correction to it is not visible until one
  happens.

## [0.5.4] - 2026-09-05

### Changed

- **`SECURITY.md` no longer advertises an automated dependency-update channel.** The page said
  dependencies are kept current automatically and named the tool that opens the update pull
  requests. That has never been true for this package: no such pull request has ever been opened
  against it. A security page is what you read before adopting a package, and a promise there is
  exactly the kind you would reasonably stop checking yourself — so it now describes only what is
  verifiable from the repository: advisories flagged by Dependabot alerts, updates reviewed and
  merged by hand, and the four checks that already ran on every gate as hard failures rather than
  reports. Nothing about the checks changed; only the claim above them did.

## [0.5.3] - 2026-09-05

### Fixed

- **A widget whose assets were never published failed completely silently.** If `public/vendor/visual-feedback/` is empty the bundles 404, no Alpine component is ever registered, and under Alpine's CSP build that is an **empty scope rather than an exception** — the panel renders server-side, and every control on it quietly does nothing. This package could already tell: its published-bundle detector has always been able to report `not published`, and the warning it fed only ever acted on `stale`, so the worst case was the one case it stayed silent for. It now says so, in the log, **including in production** — an out-of-date copy is cosmetic and stays behind `app.debug`, an inert widget is not. The message names the publish command and the path it looked for.

  **What this looks like when it bites, so you can recognize it in a report:** every status branch of the screenshot block renders at once, so a "retake" button appears three times; the character counter sits at `0` because the markup's literal never gets replaced; and the preview shows while the capture is still loading. One cause, four symptoms — all of them fixed by publishing the assets, none of them by touching the panel.

  **Upgrade:** run `php artisan vendor:publish --tag=visual-feedback-assets --force` after upgrading, as always. If you have ever wondered whether it worked, this release will tell you.

### Changed

- **`PublishedBundle::warnIfStale()` is now `warnIfUnusable()`.** The old name stopped describing what it does once it reports a missing copy as well as an out-of-date one. It is called from a shipped Blade view; if you call it yourself, rename the call.

## [0.5.2] - 2026-09-05

### Fixed

- **0.5.1 told you the wrong fix for half of a problem it had just described.** It said an action named after a JavaScript literal — `true`, `false`, `null`, `undefined` — could not be reached through index access and needed renaming. Measured against Alpine's own parser: `$wire['true'](…)` parses, and it calls your component method rather than the literal, because the string key is masked before Livewire's rewrite ever sees it. **Index access is the cure for both halves.** The two differ in *where* they fail — an operator name at parse time, a literal name at runtime — never in what fixes them.

  **Upgrade:** nothing to do if you took 0.5.1; its shipped code was correct. If you followed its documentation and renamed a method, that rename was unnecessary but harmless.

### Changed

- **The guard behind that advice did not implement it.** 0.5.1 described two classes of dead action and shipped one list of ten names, because the commit that split them was written, tested and then never pushed — the release merged its parent. The consequence was not cosmetic: the extractor filters Livewire's skip list before any check runs, so the four literal names in that list could never match, and an action called `true` or `null` was invisible to the guard whose job is finding dead controls. The split is in, and the check that pins it now covers both halves rather than the operators alone.

## [0.5.1] - 2026-09-05

### Fixed

- **The report browser's delete button did nothing under a strict Content-Security-Policy.** Both view trees shipped `wire:click="delete(…)"`. Livewire turns that into `$wire.delete(…)` before handing it to Alpine, and on a page whose policy withholds `unsafe-eval` Alpine parses directive expressions instead of compiling them — where `delete` is a JavaScript **keyword**, not the identifier the grammar expects. The expression was therefore never evaluated: the button rendered, looked entirely normal, and did nothing, with nothing thrown and nothing logged. Deleting a report is the one action whose failure you only notice by going back to check. Index access (`$wire['delete'](…)`) parses under both builds, so a single version serves every application.

  **This matters beyond the one button if you are writing your own console against the component**, and it splits in two. An action named after an **operator** — `delete in instanceof new typeof void` — is rewritten to `$wire.<name>` and never parses. An action named after a **literal** — `true false null undefined` — is left alone by Livewire, parses fine, and then calls the literal at runtime. Both give you a control that silently does nothing, and **index access cures both**: `$wire['delete'](…)`, `$wire['true'](…)`. (0.5.1 said the literal case needed a rename instead. It does not — see 0.5.2.)

  **Upgrade:** take 0.5.1 if you serve the browser under a policy without `unsafe-eval`. Nothing else changed, no configuration moves, and there is nothing to republish.

### Changed

- **0.4.2 said the shipped source carries no emoji in its comments, and that held only for the PHP files.** Four markers remained in the Blade templates that install into your vendor directory, three of them from before that release. They are gone now, so the claim is true for the whole shipped tree rather than most of it.

- **0.5.0's release note claimed the browser contained no Alpine expression. It did.** "No `x-` directive" is not the same as "no Alpine", because a `wire:` action expression is evaluated by the same parser — and that mistaken reading is what let the defect above ship. The sentence is corrected below and on the documentation page rather than quietly dropped, because it is the reasoning that failed, not just the wording.

## [0.5.0] - 2026-09-05

### Added

- **An optional report browser, for reading your feedback without building an admin.** The package's position stays "bring your own admin" — the table is public API and a real console is still yours to build. This is for the other case: filter by mode, category and period, open one report with its screenshot, delete one with its attachment files cleaned up. It renders through whichever view tree your application serves, and neither template carries an `x-` directive. **The rest of this sentence was wrong, and 0.5.1 fixes what it hid:** it read "so it works unchanged under a Content-Security-Policy that withholds `unsafe-eval`", and it did not — a `wire:` expression meets that policy too.

  **Installing the package does not expose it, and that takes two deliberate steps on your side.** The component is registered but has no route, so you reach it only through one you write. And it is gated by `viewVisualFeedbackReports`, which this package names and deliberately does not define — an undefined gate denies in Laravel, so a fresh install answers 403 rather than serving your users' feedback to anyone who guesses the component name. The check runs on every action rather than once at mount, so revoking access takes effect on the next click. [Report browser](https://docs.pushery.com/visual-feedback-for-laravel/report-browser) has the route and gate you need.

  One thing worth knowing before you write that gate: a closure whose `$user` parameter is not nullable is never called for a guest, so it denies while looking like it allows. That is Laravel's behavior rather than this package's, and it is usually what you want — but it surprises everybody once.

## [0.4.2] - 2026-09-05

### Changed

- **The shipped source carries no emoji in its comments.** Thirteen warning markers sat in the docblocks of ten files that install into your `vendor/` directory, and nothing in this package checked for them — so they had grown rather than been chosen. The warnings themselves are unchanged and still in capitals; only the pictograph in front of them is gone. Nothing you call, configure or render behaves differently.

## [0.4.1] - 2026-09-04

### Fixed

- **A widget mounted with its own `categories` offered options the server then refused.** The mount prop is documented as "the category list this widget offers" and the shipped example is a billing widget offering `billing` — a key deliberately absent from the configured list. It rendered as a normal, labeled option, and choosing it produced "The selected category is invalid" on every attempt, with nothing the reporter could do. Validation now accepts what the call site offered — including a list of numeric ids like `['101', '102']`, which PHP turns into ints on its way through an array key and the pipeline used to discard, allowing nothing at all. Trusting that list is safe because the prop is `#[Locked]`: a browser cannot widen it after mount, and a category nobody offered is still refused.
- **The documented install left an application with WireKit on an UNSTYLED widget.** `vendor:publish --tag=visual-feedback` copies the plain templates into `resources/views/vendor/visual-feedback`, and Laravel resolves that path before the ones a package registers — so the plain widget served while `ui.variant` still said `wirekit`. That much is correct and is what makes publishing the way to edit the templates. The stylesheet was not: it asked which tree was *configured*, got `wirekit`, and rendered nothing. The result on the happy path was an unpositioned trigger, an unstyled dialog, and no concealment rule for the honeypot, which lives in that stylesheet. `visual-feedback::style` now follows the tree that actually **resolves**.

  **Upgrade — and it is NOT "nothing to do" for the install this entry is about.** The stylesheet is a view, and `vendor:publish --tag=visual-feedback` copies it to `resources/views/vendor/visual-feedback/style.blade.php`. Laravel resolves your published copy before the package's, so an application that ran the documented install still has the old guard on disk and this fix cannot reach it. Re-publish it — `php artisan vendor:publish --tag=visual-feedback-views --force` — or delete that one file if you never edited it. Check first: a copy you HAVE edited will be overwritten by `--force`. If you never published the views, there is genuinely nothing to do.

  If you ran the umbrella publish and expected the WireKit tree, you have also been on the plain one all along; [View trees](https://docs.pushery.com/visual-feedback-for-laravel/view-trees) says how to get back to it.
- **A fractional `screenshot.scale` was truncated to zero and read back as one.** The capture page tells a host whose shots exceed `screenshot.max_bytes` to lower `screenshot.scale`. `env()` hands back a string, `(int) "0.5"` is `0`, and the client reads `0` as falsy and substitutes `1` — so the documented remedy produced a capture LARGER than configured and said nothing. `1.5` became `1` the same way. Integral values keep their integer type; fractional ones now survive.

## [0.4.0] - 2026-09-04

### Fixed

- **The widget works under a Content-Security-Policy without `unsafe-eval`.** It did not, and the failure was the silent kind. Alpine's CSP build parses directive expressions with a small grammar instead of evaluating them, and 25 of this package's expressions were outside it — including both handlers that open the widget, so under such a policy it could not be opened at all. A rejected expression is not degraded, it is never evaluated: the element gets an empty scope and every directive on it stops working, with nothing thrown and nothing logged. A consuming application collected uncaught errors on every page carrying the widget and switched it off rather than ship that.

  All of it now lives in registered Alpine components rather than in the templates, which is the form that parses under **both** builds — so there is no CSP variant of the views, and the templates are considerably shorter. A guard parses the rendered markup on every run and refuses any expression outside the narrow shape those components use; where Alpine's own CSP parser is installed it additionally re-proves that the shape really is inside the grammar, rather than leaving that claim asserted.

  **Upgrade:** the components are registered by a new bundle, `visual-feedback-widget.iife.js`, which `<x-visual-feedback::scripts />` emits on every page carrying the widget — about 4 KB, against the capture bundle's 268. Re-run `php artisan vendor:publish --tag=visual-feedback-assets --force` so the new file reaches `public/`; `php artisan about` names the state of both. If your policy lists the bundle path explicitly, add the second file to `script-src`. And if you have published and edited the view tree, put logic in a component and call a method from the template — an inline arrow function, a template literal or a bare `document` is what a stricter policy refuses.


## [0.3.0] - 2026-09-04

### Added

- **The published copy of the capture bundle says when it is out of date.** `php artisan about` carries its state under **Visual Feedback**, and with `APP_DEBUG=true` a stale copy also writes a warning to the log. Forgetting `vendor:publish --tag=visual-feedback-assets --force` after an upgrade is the one failure this setup can produce and was the only one with no signal at all — the old copy keeps working and is simply the previous release, so it surfaces weeks later as a report about behavior that was already fixed. The check runs on the server rather than in the browser, which is what makes it work on the very first request after an upgrade: anything shipped in the bundle would be executed by the stale copy itself.

## [0.2.0] - 2026-09-04

### Added

- **Every channel can name its own queue connection**, not just its queue — `channels.mail.connection`, `channels.database.connection`, `channels.webhook.connection`, each with an environment variable. That is the difference between report delivery having its own lane and having its own worker: a host that runs a separate worker for slow or third-party work can now route these jobs to it. Left unset, the job stays on the application default, which is what almost every installation wants.
- **The report mail says who reported it.** A "Reported by" block carries the reporter's name, whether they were a guest or a signed-in member, their email and phone when given, the submission time and the widget mode. This matters most for the shipped default: with only the mail channel enabled the report is persisted nowhere, so anything the mail omitted was gone the moment it was sent. The envelope was never a substitute — `Reply-To` carries the email only while `mail.reply_to_reporter` is on and only when a guest supplied one, and `guests.require_email` ships off; the name had no carrier at all.

### Changed

- **The WireKit view tree is chosen in configuration, not by publishing it.** `ui.variant` takes `auto`, `plain` or `wirekit`, and ships as `auto` — an application with WireKit 2.21 or newer gets the token-styled widget without configuring anything. Until now the only way to use that tree was `vendor:publish`, which meant keeping a COPY of these templates in your application, and a copy is what a package update silently leaves behind. Publishing still works and still wins; its job is now to EDIT the templates rather than to select them. `visual-feedback::style` also renders nothing while the WireKit tree is served, so an `@include` written once no longer ships CSS for a tree that is no longer rendering.

  **Upgrade:** nothing to do if you already publish the WireKit tree — a published view still takes precedence. If you have WireKit installed and want the framework-free tree, set `VISUAL_FEEDBACK_UI_VARIANT=plain`, because `auto` will now pick WireKit for you.

- **A modal widget stamps its open time when it opens, not when it mounts** — and the abuse floor now refuses a submission that carries no open time at all, while the time trap is armed. The two move together on purpose: the old stamp put a second-resolution timestamp into the rendered markup of every page carrying the widget, so the same page was byte-different from one second to the next and no full-page cache, ETag or CDN revalidation downstream could ever hit. Deferring it without closing the trap would have turned "no open time" into a way past the trap.

  **Upgrade:** if you drive the widget from your own tests, a modal now needs `->call('markOpened')` before a submission, exactly as a reporter opening the panel would. Without it the submission is refused as having no open time. An inline widget is unaffected — it is open the moment it renders. Setting `abuse.min_fill_seconds` to `0` disarms the trap and, with it, this refusal.

### Fixed

- **Three capture boundaries the documentation warned about do not exist.** Measured against the bundled renderer in the same browser the suite drives: deep stacking and clipping reproduce exactly — a negatively layered element, an opacity or transform stacking context, and a positioned descendant clipped by an ancestor's `overflow` all came back matching the live page pixel for pixel — and `text-decoration` reproduces to the declared thickness. Both are gone from the list. The `<canvas>`/WebGL/`<video>` entry was too broad in the same direction: a 2D canvas, a video frame and a WebGL canvas created with `preserveDrawingBuffer: true` all reproduce, and only the default `preserveDrawingBuffer: false` case is a real limit. A caution about something that works costs a reader the same as a missing one.
- **The screen-share hint no longer appears where the page forbids screen capture.** `Permissions-Policy: display-capture=()` leaves the API in place and makes the call reject, so the widget promised a permission prompt that never came. It asks the policy now, and the auto cascade skips an attempt it knows will fail. Where a browser exposes no way to ask, the answer is "allowed" — a missing introspection API must not take the native stage away from everyone who has it.
- **The native capture hides the same surfaces the DOM capture does.** It carried its own list of two selectors and knew nothing about the WireKit panel or about teleported overlays, so a reporter on the WireKit tree photographed the feedback form along with the page — the defect the DOM stage had already been fixed for, one stage over. There is one list now, read by both.
- **The screenshot preview carries `loading="lazy"` and `decoding="async"` in both view trees.** It holds a data URL of a full-page capture and is by far the heaviest element the widget renders, so a host auditing their own pages had a finding the package could simply not produce. Lazy rather than eager on purpose: the preview lives inside a panel the reporter has already opened, so it is never the page's LCP element.
- **US spelling throughout.** One British `acknowledgement` had reached the shipped views, the config comments and the published documentation; the spelling ratchet now names that form, so it cannot come back.

### Security

- **Reporter-typed values can no longer inject Markdown into the report mail.** The name, email and phone are rendered through a new escape that neutralizes inline Markdown openers, not just table pipes. Before this, a phone number of `[click me](http://evil.example)` reached the maintainer's inbox as a working link inside a mail that appears to come from their own tooling — measured against the converter Laravel builds for a Markdown mailable, with images arriving the same way. The escape set is deliberately narrow: the plain-text alternative is entity-decoded rather than parsed, so escaping ordinary punctuation would put visible backslashes through names like `Dr. O'Brien-Smith`.


## [0.1.0] - 2026-09-03

First public release.

### Added

- **An in-page feedback widget as a Livewire component, in modal or inline mode.** It ships with a floating button, a standalone trigger component, and a plain window event for hosts that place their own control.
- **Screenshot capture in two stages.** The browser's own screen capture is pixel-exact and asks permission once; where it is unavailable the widget falls back silently to a DOM renderer that works everywhere, including iOS. Each report records which stage produced its image, so an exact picture is distinguishable from a reconstruction.
- **The reporter sees the screenshot before sending, and can discard or retake it.** Nothing is uploaded until they attach it, and a capture the upload perimeter refuses is removed from the widget with that perimeter's own message rather than failing the whole submission.
- **Region redaction through `data-visual-feedback-redact`, effective in both capture stages.** The region is blacked out and input values are cleared before anything is captured.
- **Two view trees.** A framework-free plain tree that needs no build step, and a WireKit tree published over it, which inherits the application's design tokens and builds its trigger from WireKit's own components.
- **Delivery channels: mail, database and signed webhook, each isolated and individually queued.** A channel that fails is logged and settled on its own; the others still deliver. `VisualFeedback::extend()` adds your own.
- **Webhook deliveries are signed with HMAC-SHA256 over `{timestamp}.{rawBody}`**, the timestamp inside the MAC so a captured request cannot be replayed with a rewritten header. The secret is required: without one the channel reports itself unavailable rather than sending unauthenticated.
- **Abuse protection that needs no external service.** A honeypot, a server-anchored time trap and per-user and per-guest-IP rate limits, all three always on — an additional gate layers on top rather than replacing them. `abuse.on_error` decides whether a cache outage costs an hour of counting or refuses the form, and an interactive challenge can be wired through the same seam.
- **An upload perimeter on attachments rather than a check at submit.** Server-side MIME sniffing, byte and count caps, filename sanitization and a decompression-bomb guard. A stored file's extension is derived from its content, so a genuine PNG uploaded as `report.html` is attached as `report.png`.
- **`visual-feedback.enabled` is a kill switch on both halves.** While it is off the components render nothing and the submit path refuses every request before it reaches a rate limiter, a cache or a disk — and says so, in every locale, instead of showing a success screen for a report nobody received.
- **Retention commands: `visual-feedback:prune`, `visual-feedback:forget` and `visual-feedback:sweep-orphans`.** Reports past the retention window go with their attachments, an erasure request is answered by email, and the orphan sweep collects files whose reference count was lost.
- **Report context from the host through a provider contract**, plus per-widget mount overrides for categories, fields, recipient and capture.
- **Seven bundled locales — de, en, es, fr, it, nl, pt — every string translated in an informal register.** Only a category you add yourself needs a label of your own.
- **Built to WCAG 2.1 AA.** Both view trees hold the 44px touch target and the 16px font size below which iOS Safari zooms the page, honor `prefers-reduced-motion`, move focus to the control that was rejected, and announce the character counter from a separate live region once typing has paused.
- **Optional bridges to the rest of the fleet, each a switched-off feature when its package is absent.** `pushery/webhooks-for-laravel` takes over the fan-out, `pushery/matomo-analytics-for-laravel` tracks accepted reports as events, and `privacy.source = legal-consent` puts the sentence `pushery/legal-consent-for-laravel` published on the acknowledgment checkbox.
- **A Laravel Boost skill**, so an agent working in a consuming application knows how to adopt the package.

### Requirements

Needs PHP 8.4+, **Laravel 12 or 13** and Livewire 4.3+. The optional bridges have floors of their own: WireKit 2.21+, webhooks-for-laravel 2.0+, legal-consent-for-laravel 0.10+ and matomo-analytics-for-laravel 0.17+.

Three things are the host application's job, and the widget cannot supply them: a `<meta name="viewport" content="width=device-width, initial-scale=1">`, a `<main>` landmark, and one `<h1>`.

Two settings decide whether parts of the package work at all, and both live outside it. Attachments ride Livewire's global upload endpoint, so `temporary_file_upload.rules` in `config/livewire.php` governs the real byte cap — without it, it is Livewire's 12 MB rather than the 5 MB this package documents. And the package registers no schedule, because a package does not write into the host's scheduler: add `visual-feedback:prune` and `visual-feedback:sweep-orphans` to your own `routes/console.php`, or neither ever runs.

Everything above is covered in full at <https://docs.pushery.com/visual-feedback-for-laravel/>.

[Unreleased]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.41.0...HEAD
[0.41.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.40.1...v0.41.0
[0.40.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.40.0...v0.40.1
[0.40.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.39.0...v0.40.0
[0.39.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.38.0...v0.39.0
[0.38.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.37.1...v0.38.0
[0.37.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.37.0...v0.37.1
[0.37.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.36.0...v0.37.0
[0.36.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.35.0...v0.36.0
[0.35.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.34.1...v0.35.0
[0.34.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.34.0...v0.34.1
[0.34.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.33.0...v0.34.0
[0.33.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.32.0...v0.33.0
[0.32.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.31.0...v0.32.0
[0.31.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.30.0...v0.31.0
[0.30.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.29.1...v0.30.0
[0.29.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.29.0...v0.29.1
[0.29.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.28.0...v0.29.0
[0.28.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.27.0...v0.28.0
[0.27.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.25.1...v0.26.0
[0.25.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.25.0...v0.25.1
[0.25.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.24.2...v0.25.0
[0.24.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.24.1...v0.24.2
[0.24.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.24.0...v0.24.1
[0.24.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.23.0...v0.24.0
[0.23.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.22.0...v0.23.0
[0.22.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.20.1...v0.21.0
[0.20.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.20.0...v0.20.1
[0.20.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.19.0...v0.20.0
[0.19.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.18.1...v0.19.0
[0.18.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.18.0...v0.18.1
[0.18.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.17.0...v0.18.0
[0.17.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.16.0...v0.17.0
[0.16.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.14.4...v0.15.0
[0.14.4]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.14.3...v0.14.4
[0.14.3]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.14.2...v0.14.3
[0.14.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.14.1...v0.14.2
[0.14.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.13.2...v0.14.0
[0.13.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.13.1...v0.13.2
[0.13.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.12.1...v0.13.0

[0.12.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.12.0...v0.12.1

[0.12.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.11.0...v0.12.0

[0.11.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.10.1...v0.11.0

[0.10.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.10.0...v0.10.1

[0.10.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.9.3...v0.10.0
[0.9.3]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.9.2...v0.9.3

[0.9.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.9.1...v0.9.2

[0.9.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.9.0...v0.9.1

[0.9.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.8.0...v0.9.0

[0.8.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.7.0...v0.8.0

[0.7.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.6.0...v0.7.0

[0.6.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.5...v0.6.0

[0.5.5]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.4...v0.5.5

[0.5.4]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.3...v0.5.4

[0.5.3]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.2...v0.5.3

[0.5.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.1...v0.5.2

[0.5.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.5.0...v0.5.1

[0.5.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.4.2...v0.5.0

[0.4.2]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.4.1...v0.4.2

[0.4.1]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.4.0...v0.4.1

[0.4.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.3.0...v0.4.0

[0.3.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.2.0...v0.3.0

[0.2.0]: https://github.com/pushery/visual-feedback-for-laravel/compare/v0.1.0...v0.2.0

[0.1.0]: https://github.com/pushery/visual-feedback-for-laravel/releases/tag/v0.1.0
