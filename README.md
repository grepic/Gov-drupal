# gov-drupal

Modular Drupal 11 starter for public-sector websites (cities, counties, public
authorities, tourism boards). Universities have their own template: University-drupal. Every feature is its own
module, so a site switches on exactly what a project asks for.

*Česky níže.*

## How it works

- **gov_core** builds the content model of every `gov_*` feature module from
  its `*.gov_model.yml`: content types, fields, vocabularies with default
  terms, form and view displays and a listing page. Everything it creates
  depends on the feature module, so uninstalling the module removes it again.
  Uninstall is blocked while content of that feature exists.
- **Recipes** in `recipes/` are site profiles: a base recipe plus the features
  each kind of site usually needs.
- **gov_base** is a plain, accessible theme meant to be restyled per project.

### Features

| Module | What it adds |
|---|---|
| gov_accessibility (required) | Content check on save (alt text, headings, link text, tables), whole-site report `/admin/reports/gov-accessibility` with a weekly rescan, visible focus styles |
| gov_security (required) | Security headers, no generator tag |
| gov_seo | Meta and Open Graph tags, JSON-LD (Article, Event, FAQ, GovernmentService…); automatic titles with the content type, description and canonical link where missing, share image made from the title, X cards, breadcrumbs, /sitemap.xml with every language, and a Search and sharing box on node forms |
| gov_media | Alt text drafted on save from the file name (or an AI service, optional), Content → Alt text to check for automatic alt text, missing alt text and videos that need captions |
| gov_performance | Page cache for visitors (5 minutes), dynamic cache, BigPipe, CSS and JS aggregation, WebP for every image style, image fields shown through the large style |
| gov_search | Synonyms, JSON search API `/api/gov/search`, `/llms.txt` with services, departments, FAQs and news for AI assistants, search words report (`/admin/reports/gov-search`, no visitor data) |
| gov_redirects | Legacy URL redirects with CSV import (`drush gov:redirects-import`); `GET /api/gov/redirect?path=` for a headless frontend |
| gov_news | News articles with topics |
| gov_events | Events with upcoming listing and iCal feed `/events/calendar.ics`; department calendars `/events?department=12` |
| gov_departments | Departments and services; "I want to…" icon tiles on the home page; link to each department's calendar |
| gov_directory | Staff directory |
| gov_documents | Documents, forms and reports library |
| gov_meetings | Meetings, agendas and minutes |
| gov_alerts | Site-wide emergency banner |
| gov_bids | Bids and RFPs, closed automatically after the deadline |
| gov_faq | FAQ |
| gov_jobs | Job openings |
| gov_maps | Locations and a Leaflet map page `/map` |
| gov_workflow | Draft, review, published, archived; author and approver roles; "Unpublish on" date per page (cron) |
| gov_tourism | Listings, itineraries, towns |
| gov_econdev | Available properties and incentives |
| gov_forms | Online forms defined one field per line (same syntax as gov-wordpress), file attachments, error messages, spam traps, stored submissions, email; routing by answer ("Pothole = roads@city.gov"), reference numbers residents track at `/request-status` (and `/api/gov/requests/{ref}`) with an email at each status change, limits for registrations, a submission can become a draft event, listing, business, story or facility booking; JSON API `/api/gov/forms/{id}` (JSON or multipart with files); any page can show a form |
| gov_analytics | GA4 with Consent Mode v2 and a consent banner; settings at `/admin/config/gov/analytics` |
| gov_newsletter | Email updates with topics (news, events, meetings, alerts), double opt-in, one-click unsubscribe, CSV export, webhook to GovDelivery/Mailchimp; "notify me": first publish of a mapped type calls the webhook and can email subscribers; `POST /api/gov/subscribe?_format=json` for a headless frontend |
| gov_multilingual | Core Language and Content Translation for every gov type (Spanish added), shared dates and numbers, language switcher; "Machine translation button" block that loads Google Translate only when pressed |
| gov_sso | Staff sign-in with OpenID Connect (Entra ID, Okta, Google, Keycloak): PKCE, allowed domains, group-to-role mapping |
| gov_facilities | Parks, halls and rooms for rent: capacity, amenities, rates, hours, virtual tour, rental packet, booking link or form, map point; times already booked on the page and at `/api/gov/facilities/{id}/availability`; booking requests that refuse taken times, confirmed by email when staff publish them |
| gov_programs | Classes and recreation programs: dates, ages, fee, places, registration link or form with a limit |
| gov_boards | Boards and commissions: members, open seats, apply form, recent meetings |
| gov_donations | Ways to give: goal, progress bar, Donate and monthly giving links to an outside page (no payments on the site); sponsors and partners by level |
| gov_timeline | History milestones and a timeline block |
| gov_slides | Home page slides, accessible, no autoplay unless switched on (with Pause) |
| gov_social | Social profile links in the footer, plain share links on pages (no tracking scripts) |
| gov_portfolio | Company sites: projects and case studies |
| gov_testimonials | Client quotes; cannot be published without the person's consent |
| gov_pricing | Price list and plans, recommended plan |
| gov_gallery | Photo albums, video, audio, oral histories and stories with transcripts, in collections; stories need the person's consent before they are published |
| gov_business | Business and tenant directory: categories, ownership tags, suite, hours, contacts, map point |
| gov_stats | "By the numbers" figures band on the home page, plus target, trend, period and strategic goal for a performance dashboard |
| gov_capital_projects | Capital improvement projects: status, budget, funding, dates, percent complete, contractor, updates, map pin; `/capital-projects` |
| gov_engagement | Get involved: open comment periods with dates, how to take part, survey, hearing, comment form, what we heard; `/get-involved` shows open ones |
| gov_closures | Road, lane and sidewalk closures with detour and map pin; `/road-closures` shows current ones |
| gov_volunteer | Volunteer opportunities: when, where, how many, ages, skills, sign-up; `/volunteer` |
| gov_lookup | "What's my trash day and district?" by street address: `/my-address`, `/api/gov/lookup?address=` |
| gov_portal | "Members only" switch on every content type, a Member role, node access grants that hide that content from listings, search and the API; its files move to the private file system (needs `$settings['file_private_path']` in `settings.php`) |

### Recipes

`gov_base`, `gov_full` (every feature on), `gov_headless` (read-only JSON:API for the Next.js front end), `gov_company_website`, `gov_municipal_standard`, `gov_small_town`,
`gov_tourism_destination`, `gov_economic_development`, `gov_large_city`.

## Quick start

```bash
composer install
vendor/bin/drush site:install minimal --db-url=sqlite://sites/default/files/.ht.sqlite -y
vendor/bin/drush recipe ../recipes/gov_municipal_standard
vendor/bin/drush gov:features
```

Switching features:

```bash
vendor/bin/drush gov:enable gov_tourism
vendor/bin/drush gov:disable gov_faq            # refuses while FAQ content exists
vendor/bin/drush gov:profile gov_small_town --dry-run
vendor/bin/drush gov:demo web/modules/custom/gov_core/demo/riverton.json   # demo content (same file as WordPress)
vendor/bin/drush gov:import-site https://www.oldcity.gov --limit=200 --dry-run   # copy pages from an old site + redirects
```

## Tests

`tests/run.sh` installs a throwaway SQLite site, applies the municipal recipe,
then the full recipe and runs `tests/smoke.php` (content model,
config schema, listings, iCal, alerts, bids, accessibility check, redirects,
search, JSON-LD, workflow, forms, analytics, members-only access, newsletter, translations, SSO, company features, uninstall guard). CI runs it on PHP 8.3 and 8.4.

---

## Česky

Modulární startovací šablona Drupal 11 pro weby měst, okresů, veřejných
institucí, turistických organizací a univerzitních pracovišť. Každá
funkčnost je samostatný modul, takže se pro každou zakázku zapne jen to, co
požaduje.

- `gov_core` podle souboru `*.gov_model.yml` vytvoří typy obsahu, pole,
  taxonomie, zobrazení a výpis. Při odinstalaci modulu se vše zase odstraní;
  dokud existuje obsah, odinstalaci nepustí.
- Recepty v `recipes/` jsou profily typů webů.
- Přepínání: `drush gov:enable`, `drush gov:disable`, `drush gov:profile`.
- Testy: `tests/run.sh`.

## Designy

Šablona má 4 designy se stejným HTML, v css/designs.css. Vybírají se v Vzhled → Nastavení → (téma) → Design; recepty nastaví výchozí design podle typu webu. Barvy a písma odpovídají Next.js šabloně a splňují kontrast WCAG 2.1 AA.
