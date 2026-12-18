<p align="center">
  <a href="https://github.com/pushery/visual-feedback-for-laravel">
    <img src="https://raw.githubusercontent.com/pushery/visual-feedback-for-laravel/main/art/header.png" alt="Visual Feedback for Laravel" width="100%">
  </a>
</p>

# Visual Feedback for Laravel

[![Latest Version](https://img.shields.io/packagist/v/pushery/visual-feedback-for-laravel.svg)](https://packagist.org/packages/pushery/visual-feedback-for-laravel)
[![PHP Version](https://img.shields.io/packagist/dependency-v/pushery/visual-feedback-for-laravel/php.svg)](https://packagist.org/packages/pushery/visual-feedback-for-laravel)
[![Laravel Versions](https://badge.laravel.cloud/badge/pushery/visual-feedback-for-laravel?style=flat)](https://packagist.org/packages/pushery/visual-feedback-for-laravel)
[![Livewire 4.3.4+](https://img.shields.io/badge/Livewire-4.3.4%2B-FB70A9?logo=livewire&logoColor=white)](https://livewire.laravel.com)
[![License](https://img.shields.io/packagist/l/pushery/visual-feedback-for-laravel.svg)](LICENSE)

[![Tests: Pest 5](https://img.shields.io/badge/tests-Pest%205-8BC34A.svg)](https://pestphp.com)
![Coverage: 100%](https://img.shields.io/badge/coverage-100%25-brightgreen.svg)
![Type coverage: 100%](https://img.shields.io/badge/types-100%25-brightgreen.svg)
[![PHPStan: level 10](https://img.shields.io/badge/PHPStan-10-blue.svg)](https://phpstan.org)
[![Code style: Pint](https://img.shields.io/badge/code%20style-pint-orange.svg)](https://laravel.com/docs/pint)
![Tested on: PostgreSQL + MySQL](https://img.shields.io/badge/tested%20on-PostgreSQL%20%2B%20MySQL-336791.svg)
![Mutation score: ≥85%](https://img.shields.io/badge/mutation-%E2%89%A585%25-blueviolet.svg)

In-page feedback widget with client-side screenshot capture for Laravel and Livewire.

Your users see the bug. This gets you the picture — plus the browser, the viewport,
the URL and the scroll position they were at — without asking them to explain any of it.

## Install

```bash
composer require pushery/visual-feedback-for-laravel
php artisan vendor:publish --tag=visual-feedback
```

Then place the widget once in your layout and point the mail channel somewhere —
`VISUAL_FEEDBACK_MAIL_TO` ships empty, and until a channel can carry a report the widget tells
the reporter that it did not go through. Needs PHP 8.4+ (tested on 8.4.27, 8.5.x and 8.6.x), Laravel 12+
and Livewire 4.3.4+. Its tables are tested on PostgreSQL 18.7 and MySQL 8.4.13.

To publish one part on its own and edit the copy, name its tag:

```bash
php artisan vendor:publish --tag=visual-feedback-config
php artisan vendor:publish --tag=visual-feedback-views
php artisan vendor:publish --tag=visual-feedback-lang
```

The configuration lands in `config/visual-feedback.php`, the views in
`resources/views/vendor/visual-feedback` and the translations in `lang/vendor/visual-feedback`,
where Laravel reads them before the package's own.

## What it does

- A Livewire widget in **modal or inline** mode — built-in floating button, standalone trigger,
  or a plain window event if you place your own.
- **Screenshot capture in two stages**: the browser's own screen capture where it exists,
  falling back silently to a DOM renderer that works everywhere, including iOS. The report
  records which stage the browser says produced the image.
- **Cropping and marking before it is sent**: the reporter can cut a capture down and mark it
  with arrows, lines, ellipses, rectangles and freehand lines, by pointer or keyboard alone, and
  only the edited picture is uploaded.
- **Region redaction** that holds in *both* stages — the area is blacked out and input values
  cleared before anything is captured.
- **Two view trees** — framework-free, or WireKit components that inherit your design tokens.
- **Delivery channels**: mail, database and signed webhook, each isolated, individually queued,
  extensible with your own.
- **Abuse protection with no external service** — honeypot, server-anchored time trap and rate
  limits, running underneath any gate you add rather than instead of it, so a challenge provider
  being down can never leave the form unprotected. The honeypot and the time trap depend on
  nothing outside the request; the rate limits go through your cache, and what happens when that
  is down is a setting. The one deliberate off switch is `abuse.min_fill_seconds = 0`, which
  disarms the time trap — the value test suites reach for, and worth checking before it reaches
  a published config. Cloudflare Turnstile ships as an option: with its two keys set, the form
  shows the widget and each report needs a token Cloudflare accepts.
- Built to **WCAG 2.1 AA**, proven rather than asserted: a full axe sweep over every widget state
  in both trees, a keyboard-only run through the whole flow, and contrast measured on the values
  the browser actually rendered.

## Documentation

Full docs: **[docs.pushery.com/visual-feedback-for-laravel](https://docs.pushery.com/visual-feedback-for-laravel/)**

- [Installation](https://docs.pushery.com/visual-feedback-for-laravel/installation) — requirements, publish tags, where the widget goes
- [Configuration](https://docs.pushery.com/visual-feedback-for-laravel/configuration) — every config key and its environment variable
- [The capture cascade](https://docs.pushery.com/visual-feedback-for-laravel/capture) — the two stages, and which one produced a report
- [Placing the trigger](https://docs.pushery.com/visual-feedback-for-laravel/placing-the-trigger) — the built-in button, your own, or the window event, and the props of one widget, a notice of yours above the fields among them
- [View trees](https://docs.pushery.com/visual-feedback-for-laravel/view-trees) — framework-free, or WireKit with your design tokens
- [Delivery channels](https://docs.pushery.com/visual-feedback-for-laravel/delivery-channels) — mail, database, signed webhook, and adding your own, including one that holds for some requests only
- [Report browser](https://docs.pushery.com/visual-feedback-for-laravel/report-browser) — the optional view over
  the reports table: route it, open the gate
- [Abuse protection](https://docs.pushery.com/visual-feedback-for-laravel/abuse-protection) — what the floor covers on its own, and the seam for
  adding your own gate
- [Privacy and retention](https://docs.pushery.com/visual-feedback-for-laravel/privacy-and-retention) — the notice, and how long anything is kept
- [Accessibility](https://docs.pushery.com/visual-feedback-for-laravel/accessibility) — what is proven, and the three things your page owes
- [Integration contract](https://docs.pushery.com/visual-feedback-for-laravel/integration-contract) — CORS, CSP, and what the DOM stage does
  not reproduce
- [Testing](https://docs.pushery.com/visual-feedback-for-laravel/testing) — driving the widget from
  your own suite, and what the bundled suites already prove

## Third-party notices

[html2canvas-pro](https://github.com/yorickshan/html2canvas-pro) 2.5.0 (MIT) is bundled, and since
0.6.0 it sits in a file of its own: `visual-feedback-renderer.iife.js` for the classic build,
`visual-feedback.chunk.js` for the ESM one. Neither is loaded until a screenshot is actually
taken. The version and the filename are both named so you can match an advisory against what
you actually ship -- and, if you serve the bundles from your own origin, know which file has to
be there for a capture to succeed.

## Security

Please review the [security policy](SECURITY.md) and report vulnerabilities
privately rather than opening a public issue.

## Built by PUSHERY

This package is built and maintained by [PUSHERY](https://www.pushery.com) — a
Berlin-based studio building Laravel applications, SaaS products, and open-source
tools.

Building a Laravel UI? [WireKit](https://www.wirekit.app) is PUSHERY's open-source
Livewire component kit, and the widget's second view tree is built with it.
Browse the rest of our work at [pushery.com](https://www.pushery.com).

## License

The MIT License (MIT). See [LICENSE](LICENSE) for details.
