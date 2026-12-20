# gov-drupal

Modular Drupal 11 starter for public-sector websites (cities, counties, public
authorities, tourism boards, university units). Every feature is its own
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
| gov_accessibility (required) | Content check on save (alt text, headings, link text, tables), visible focus styles |
| gov_security (required) | Security headers, no generator tag |
| gov_seo | Meta and Open Graph tags, JSON-LD (Article, Event, FAQ, GovernmentService…) |
| gov_search | Synonyms, JSON search API `/api/gov/search`, `/llms.txt` |
| gov_redirects | Legacy URL redirects with CSV import (`drush gov:redirects-import`) |
| gov_news | News articles with topics |
| gov_events | Events with upcoming listing and iCal feed `/events/calendar.ics` |
| gov_departments | Departments and services |
| gov_directory | Staff directory |
| gov_documents | Documents, forms and reports library |
| gov_meetings | Meetings, agendas and minutes |
| gov_alerts | Site-wide emergency banner |
| gov_bids | Bids and RFPs, closed automatically after the deadline |
| gov_faq | FAQ |
| gov_jobs | Job openings |
| gov_maps | Locations and a Leaflet map page `/map` |
| gov_workflow | Draft, review, published, archived; author and approver roles |
| gov_tourism | Listings, itineraries, towns |
| gov_econdev | Available properties and incentives |
| gov_forms | Online forms defined one field per line (same syntax as gov-wordpress), error messages, spam traps, stored submissions, email |
| gov_analytics | GA4 with Consent Mode v2 and a consent banner; settings at `/admin/config/gov/analytics` |
| gov_newsletter | Email updates with topics, double opt-in, one-click unsubscribe, CSV export, webhook to GovDelivery/Mailchimp; `POST /api/gov/subscribe?_format=json` for a headless frontend |
| gov_multilingual | Core Language and Content Translation for every gov type (Spanish added), shared dates and numbers, language switcher |
| gov_sso | Staff sign-in with OpenID Connect (Entra ID, Okta, Google, Keycloak): PKCE, allowed domains, group-to-role mapping |
| gov_portfolio | Company sites: projects and case studies |
| gov_testimonials | Client quotes; cannot be published without the person's consent |
| gov_pricing | Price list and plans, recommended plan |
| gov_portal | "Members only" switch on every content type, a Member role, node access grants that hide that content from listings, search and the API |

### Recipes

`gov_base`, `gov_full` (every feature on), `gov_company_website`, `gov_municipal_standard`, `gov_small_town`,
`gov_tourism_destination`, `gov_economic_development`, `gov_university_unit`.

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
