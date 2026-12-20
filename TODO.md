# TODO – šablony pro weby měst a úřadů (Gov-wordpress, Gov-drupal, Gov-next)

Kontrolní seznam všeho, co je hotové a co ještě chybí. Platí pro všechny tři platformy.
Odškrtávat průběžně. Konkrétní data ze zakázek sem nepatří (repozitáře jsou veřejné).

Legenda: **WP** = Gov-wordpress, **D** = Gov-drupal, **N** = Gov-next.

## 1. Funkce (moduly, které jdou zapnout a vypnout)

### Hotovo
- [x] Novinky, akce s kalendářem a .ics, služby, odbory, adresář, zasedání (program, zápisy, video), dokumenty, zakázky (bids), FAQ, pracovní místa – WP, D, N
- [x] Výstražný banner, vyhledávání s API pro AI a log hledaných slov, přesměrování starých adres s API – WP, D, N
- [x] Online formuláře bez omezení počtu, export, routování podle odpovědi na odbor, limit míst, návrh akce od veřejnosti jako koncept, JSON API – WP, D, N
- [x] Zařízení a pronájem prostor, kurzy a programy s kapacitou, komise a výbory, dary, historie (timeline), slidy na úvodní stránce – WP, D, N
- [x] Newsletter s odběrem podle témat a „notify me“ při publikaci – WP, D, N (N: přihlášení)
- [x] Sdílení a profily sociálních sítí bez cizích skriptů, tlačítko Google Translate až po kliknutí – WP, D, N
- [x] GA4 se souhlasem (Consent Mode v2) – WP, D, N
- [x] Redakční workflow, role, datum stažení stránky („Unpublish on“) – WP, D (N jen zobrazuje)
- [x] Portál pro členy, SSO (OIDC) – WP, D
- [x] Vícejazyčnost (španělština), hreflang, přepínač – WP, D, N
- [x] Přístupnost: kontrola obsahu při uložení, kontrast designů v testech, stránka přístupnosti – WP, D, N
- [x] Designy: 4 přepínatelné designy se stejným HTML (20. 12.) – WordPress: Vzhled → Editor → Styly; Drupal: Vzhled → Nastavení → Design (recepty volí výchozí); Next: GOV_THEME. Barvy jsou v Next themes.css, do WP a Drupalu je převádí tools/designs.py (kopie ve složce grepic-sablony/tools), kontrast WCAG AA hlídají testy.
- [x] Automatické SEO (20. 12.): titulky s typem obsahu, popisek a canonical, obrázek ke sdílení z titulku, X karty, drobečková navigace, /sitemap.xml se všemi jazyky, box „Search and sharing“ – gov_seo
- [x] Alt texty při uložení (název souboru, volitelně AI) a seznam Obsah → Alt text to check, videa bez titulků – gov_media
- [x] Rychlost: page cache, BigPipe, agregace CSS a JS, WebP ve všech stylech obrázků – gov_performance
- [ ] robots.txt: doplnit řádek Sitemap: https://domena/sitemap.xml při nasazení
- [x] Firemní weby: projekty, reference se souhlasem, ceník – WP, D, N
- [x] RSS po sekcích – WP (core), D (core), N (`/<sekce>/feed.xml`)
- [x] Přílohy ve formulářích (do 10 MB, kontrola typu), referenční číslo žádosti a stránka „stav žádosti“, e-mail při změně stavu – WP, D, N
- [x] Rezervace zařízení bez dvojí rezervace, obsazené termíny na stránce zařízení, virtuální prohlídka a pronájmový balíček ke stažení – WP, D, N
- [x] Kalendáře po odborech (filtr a .ics za odbor) – WP, D, N
- [x] Rychlé odkazy „Chci…“ s ikonami, čísla na úvodní stránce, mapa všeho na `/map` – WP, D, N
- [x] Média: fotky, video, audio, orální historie s přepisem, příběhy od veřejnosti se souhlasem – WP, D, N
- [x] Adresář firem a nájemců, sponzoři podle úrovní, měsíční dary – WP, D, N
- [x] Rozdělení 20. 12.: Gov-* jsou jen pro města, okresy a úřady; univerzitní moduly přesunuty do University-wordpress, University-drupal a University-next – WP, D, N
- [x] Investiční projekty (CIP): stav, rozpočet, financování, termíny, % hotovo, dodavatel, mapa, průběžné zprávy – WP, D, N
- [x] Zapojení veřejnosti „Get involved“: otevřené připomínky s termíny, průzkum, veřejné projednání, formulář, „co jsme slyšeli“ – WP, D, N
- [x] Uzavírky silnic, pruhů a chodníků s objížďkou a mapou; seznam ukazuje jen aktuální – WP, D, N
- [x] Dobrovolnické příležitosti s počtem lidí, věkem, dovednostmi a přihláškou – WP, D, N
- [x] „Co platí pro mou adresu“: den odvozu odpadu a recyklace, obvod a zastupitel, volební místnost; stránka i API – WP, D, N
- [x] Ukazatele výkonu u čísel na úvodní stránce: cíl, trend, období, strategický cíl – WP, D, N
- [x] Profil a recept „large city“ (velké město nebo okres) – WP, D
- [x] Týdenní kontrola přístupnosti celého webu s přehledem pro správce, llms.txt pro AI vyhledávání – WP, D, N
- [x] Demo soubory: jeden JSON naplní WP (`wp gov demo`), Drupal (`drush gov:demo`) i Next (`GOV_DEMO_FILE`); import starého webu přes sitemap – WP, D, N

### Chybí
- [ ] Vyhledání podle adresy z GIS (ArcGIS, geokódování) místo seznamu ulic v zónách – WP, D, N
- [ ] Dashboard výkonu jako samostatná stránka s grafy a historií hodnot – WP, D, N
- [ ] Hlášení problémů na mapě (311 s bodem na mapě, napojení SeeClickFix nebo Salesforce) – WP, D, N
- [ ] Zápis zastupitelstva: hlasování jednotlivých členů a živé vysílání u jednání – WP, D, N
- [ ] N: itineráře a pobídky (econdev) – N
- [ ] SMS upozornění přímo (Twilio, Everbridge), teď přes webhook – WP, D
- [ ] GA4 konverze: odeslaný formulář a dar jako klíčové události (teď jen kliky na kontakty, soubory a odchozí odkazy) – WP, D, N
- [ ] Integrace plateb (Paymentus, Stripe), teď jen odkaz na platební portál – WP, D, N
- [ ] Překlad rozhraní šablon do španělštiny (.po u WP, interface translation u D) – WP, D
- [ ] Příručka pro redaktory (PDF + krátká videa) a školení – všechny
- [ ] Migrační skripty pro exporty CivicPlus, Granicus a Revize (import přes sitemap už je hotový) – WP, D

## 2. Testy a kvalita
- [x] Unit testy a integrační testy WP (PHPUnit s MySQL v CI), phpcs – WP
- [x] Smoke test celé instalace z receptu (802 kontrol) – D
- [x] Vitest, build a kontrola všech stránek v CI – N
- [ ] Automatický test přístupnosti v CI (axe nebo Pa11y na hlavních stránkách) – WP, D, N
- [ ] Lighthouse CI s limity výkonu (LCP, CLS) – N, WP, D
- [ ] End-to-end testy v prohlížeči (Playwright): formulář, vyhledávání, přepnutí jazyka – N, WP, D
- [ ] Test na živé instalaci WordPressu (docker compose) před každým vydáním – WP

## 3. Infrastruktura a provoz
- [ ] Repozitáře přepnout na soukromé (jen Marek v nastavení GitHubu)
- [ ] Hosting: vybrat a připravit (Drupal: Pantheon nebo Acquia; WordPress: WP Engine, Kinsta nebo vlastní VPS; Next: Vercel nebo Node v Dockeru)
- [ ] Prostředí dev, staging, produkce a nasazení z GitHub Actions (deploy po merge do main)
- [ ] Domény a DNS, TLS certifikáty, přesměrování www/bez www
- [ ] CDN a WAF (Cloudflare): ochrana proti DDoS, cache, bot management
- [ ] Zálohy: denně, 30 dní, mimo hosting (S3 nebo R2), čtvrtletní test obnovy
- [ ] Monitoring dostupnosti (99,9 % SLA), upozornění e-mailem a SMS, stavová stránka
- [ ] Sledování chyb (Sentry) a logy s dobou uchování podle smlouvy
- [x] Bezpečnostní aktualizace: Dependabot zapnutý 20. 12. na Markovo ano (balíčky týdně, nejvýš 5 PR; GitHub Actions měsíčně)
- [ ] Plán obnovy po havárii (RTO, RPO) jako dokument k nabídkám
- [ ] Odesílání e-mailů (Postmark nebo SendGrid), SPF, DKIM a DMARC na doméně klienta
- [ ] Ochrana osobních údajů: zásady, cookie lišta, doba uchování záznamů z formulářů a newsletteru
- [ ] Google Search Console a odeslání sitemap u každého spuštěného webu
- [ ] Dokumentace nasazení a předání (runbook) pro každý web

## 4. Obchod a nabídky
- [x] Matice požadavků s pokrytím WP / Drupal / Next (soukromá kopie mimo repozitáře)
- [ ] Ceník šablon a provozu (hosting, údržba, SLA) pro nabídky
- [ ] Referenční demo weby na vlastní doméně (po spuštění hostingu)

## Design (modern skin, Dec 2026)

The look is shared by WordPress, Drupal and Next.js: utility bar, header with
main task button, picture hero with search, "I want to…" tiles over the hero,
cards with pictures and date stamps, figures band and a full footer (classes
`k-*`). Each design changes colours, fonts, corner radius, hero layout and the
artwork. Layout patterns follow current award-winning sites (no copying):
West Palm Beach and Richland County (Granicus Website of the Year), Port St.
Lucie, Boston.gov brand, Carnegie Mellon (Webby 2026), the UW homepage case
study, Forage Kitchen and the Owner.com 2026 restaurant list.

- Fonts: bundled, SIL Open Font License (licence next to each file).
- Pictures: drawn in code, ours to ship. A post's own photo replaces the
  picture on its card.
- Regenerate: `tools/skin.py`, `tools/wpskin.py`, `tools/drskin.py` (kept with
  the project files, not in this repo).
