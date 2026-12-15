# Pitchline Roof Estimates

A WordPress plugin that puts a roof replacement estimator on a roofer's website. Homeowners answer five questions and see a price range right away. The roofer gets a complete lead in WordPress, by email and by webhook.

**Try it:** [the estimator](https://playground.wordpress.net/?blueprint-url=https://vaibhav-kumar-dev.github.io/pitchline-roof-estimator/blueprint.json) or [the admin side](https://playground.wordpress.net/?blueprint-url=https://vaibhav-kumar-dev.github.io/pitchline-roof-estimator/blueprint-admin.json). Both open a real WordPress site in your browser through WordPress Playground, with the plugin installed and sample leads added. It takes about 20 seconds to start.

**Overview page:** https://vaibhav-kumar-dev.github.io/pitchline-roof-estimator/

> Demo with made-up data. Summit Ridge Roofing and every lead are invented. Emails use the reserved `.example` ending and phone numbers use 555-01xx.

![The estimator](docs/img/estimator.jpg)

## What it does

**For homeowners**
- Roof size, slope, material, old layers to remove, gutters, skylights and a ridge vent
- A live price range with the lines that make it up, and how long the material lasts
- A short contact form. Nothing is sent until they ask for the estimate
- A compact price bar that stays in view on phones

**For the roofer**
- Overview: new leads this month, open pipeline, won work, average estimate, lead stages and materials asked for
- Each lead keeps the contact details, the roof details and the exact price lines the homeowner saw
- Status per lead: new, contacted, inspection booked, won, lost
- Their own rates per square foot for each material, tear-off and extras
- Email alert and an optional webhook for Zapier, Make, n8n or a HubSpot workflow

![Overview in WordPress admin](docs/img/overview.jpg)

## How it is built

- `includes/class-pricing.php` is the price engine. It is plain PHP with no WordPress calls, so it is tested on its own.
- The browser runs the same maths for the live range. When the lead is sent, the server cleans the input and works the price out again, so a visitor cannot change the number that reaches the roofer.
- Leads are a private post type. They get WordPress's own list screen, search, trash and user roles.
- Public REST endpoints, with a hidden spam field, a limit of 5 requests an hour from one address, and checked name, email and ZIP code.
- The shortcode only prints a container. `assets/estimator.js` builds the form with no libraries, and all styles are scoped so the theme is left alone.

| Method | Path | Use |
| --- | --- | --- |
| POST | `/wp-json/pitchline/v1/estimate` | Price for a roof, nothing saved |
| POST | `/wp-json/pitchline/v1/leads` | Save a lead, email the roofer, call the webhook |

![A lead](docs/img/lead.jpg)

## Install

1. Download `docs/pitchline-estimator.zip` and upload it under Plugins, Add New.
2. Activate it and set your prices under Pitchline, Rates and alerts.
3. Add `[pitchline_estimator]` to a page. Options: `title`, `company`, `phone`.

Requires WordPress 6.4+ and PHP 7.4+.

## Tests

```bash
php tests/test-pricing.php   # 20 checks for the price engine
```

`docs/blueprint.json` sets up the Playground demo: it installs the plugin from this repo's Pages site, then runs `docs/seed.php` to add the estimate page and sample leads.

![Rates and alerts](docs/img/rates.jpg)

Built by Vaibhav Kumar. Licensed under GPL-2.0-or-later, like WordPress.
