<?php

/**
 * @file
 * Smoke test run inside Drupal: drush php:script tests/smoke.php
 *
 * Expects gov_core and all gov_* modules installed (tests/run.sh does that).
 */

declare(strict_types=1);

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\gov_accessibility\Checker;
use Drupal\gov_core\ModelManager;
use Drupal\gov_events\Ical;
use Drupal\gov_redirects\Normalizer;
use Drupal\gov_search\Synonyms;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\Request;

$failures = 0;
$checks = 0;
$ok = static function (bool $cond, string $what) use (&$failures, &$checks): void {
  $checks++;
  if (!$cond) {
    $failures++;
    fwrite(STDERR, "FAIL: $what\n");
  }
};

$etm = \Drupal::entityTypeManager();

// 1. Content model.
foreach (['gov_news', 'gov_event', 'gov_department', 'gov_service', 'gov_person', 'gov_document', 'gov_meeting', 'gov_alert', 'gov_bid', 'gov_faq', 'gov_job', 'gov_location', 'gov_listing', 'gov_itinerary', 'gov_property', 'gov_incentive'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "node type $bundle exists");
}
$ok((bool) $etm->getStorage('field_config')->load('node.gov_event.field_event_start'), 'event start field');
$ok((bool) $etm->getStorage('field_config')->load('node.gov_meeting.field_public_body'), 'meeting public body reference');
$ok(count($etm->getStorage('taxonomy_term')->loadByProperties(['vid' => 'gov_public_body'])) === 4, 'default terms seeded');
$ok(strlen(ModelManager::fieldName('gov_department', 'processing_time')) <= 32, 'field names fit 32 characters');

// 2. Config schema of everything gov_core created.
$checker = new class {
  use SchemaCheckTrait;

  public function check(string $name, array $data) {
    return $this->checkConfigSchema(\Drupal::service('config.typed'), $name, $data);
  }

};
foreach (\Drupal::configFactory()->listAll() as $name) {
  if (preg_match('/(gov_|field_gov_|\.gov_)/', $name)) {
    $result = $checker->check($name, \Drupal::config($name)->get());
    $ok($result === TRUE, "config schema: $name " . (is_array($result) ? json_encode(array_slice($result, 0, 3)) : ''));
  }
}

// 3. Events: listing shows only upcoming, iCal feed.
$future = (new DrupalDateTime('+10 days', 'UTC'))->format('Y-m-d\TH:i:s');
$past = (new DrupalDateTime('-10 days', 'UTC'))->format('Y-m-d\TH:i:s');
$e1 = Node::create(['type' => 'gov_event', 'title' => 'Future concert', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $future]);
$e1->save();
Node::create(['type' => 'gov_event', 'title' => 'Past fair', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $past])->save();
$view = \Drupal\views\Views::getView('gov_event');
$view->setDisplay('page_1');
$view->execute();
$titles = array_map(fn($r) => $r->_entity->label(), $view->result);
$ok($titles === ['Future concert'], 'events listing shows upcoming only: ' . json_encode($titles));
$ics = \Drupal::classResolver(\Drupal\gov_events\Controller\IcalController::class)->feed()->getContent();
$ok(substr_count($ics, 'BEGIN:VEVENT') === 1 && str_contains($ics, 'SUMMARY:Future concert'), 'iCal feed');
$ok(str_contains(Ical::fold(str_repeat('x', 200)), "\r\n "), 'iCal folding');

// 4. Alerts.
$a1 = Node::create(['type' => 'gov_alert', 'title' => 'Boil water notice', 'status' => 1, 'field_alert_severity' => 'emergency']);
$a1->save();
Node::create(['type' => 'gov_alert', 'title' => 'Old closure', 'status' => 1, 'field_alert_severity' => 'info', 'field_alert_expires' => $past])->save();
$active = array_map(fn($n) => $n->label(), gov_alerts_active());
$ok($active === ['Boil water notice'], 'only unexpired alerts: ' . json_encode($active));

// 5. Bids close after the deadline.
Node::create(['type' => 'gov_bid', 'title' => 'Website RFP', 'status' => 1, 'moderation_state' => 'published', 'field_bid_number' => '27-01', 'field_bid_status' => 'open', 'field_bid_due' => $past])->save();
$ok(gov_bids_close_expired() === 1, 'expired bid closed');

// 6. Accessibility check on save.
$page = Node::create(['type' => 'gov_news', 'title' => 'Budget', 'status' => 1, 'moderation_state' => 'published', 'field_gov_body' => ['value' => '<p><img src="x.jpg"> <a href="/b.pdf">click here</a></p>', 'format' => 'plain_text']]);
$page->save();
$codes = array_column(gov_accessibility_issues((int) $page->id()), 'code');
$ok(in_array('img-alt-missing', $codes, TRUE) && in_array('link-generic', $codes, TRUE), 'accessibility issues stored: ' . json_encode($codes));
$ok(Checker::check('<h2>Parks</h2><p><a href="/parks">All parks</a></p>') === [], 'clean content passes');

// 7. Redirects.
\Drupal::database()->merge('gov_redirects')->key('source', Normalizer::normalize('/Departments/Parks.aspx'))->fields(['target' => '/departments/parks', 'code' => 301])->execute();
$ok((bool) \Drupal::database()->select('gov_redirects', 'r')->fields('r', ['id'])->condition('source', Normalizer::normalize('/departments/PARKS.aspx'))->execute()->fetchField(), 'redirect lookup is case-insensitive');

// 8. Search API with synonyms.
\Drupal::configFactory()->getEditable('gov_search.settings')->set('synonyms', 'trash pickup = solid waste')->save();
Node::create(['type' => 'gov_service', 'title' => 'Solid waste collection', 'status' => 1, 'moderation_state' => 'published'])->save();
$res = json_decode(\Drupal::classResolver(\Drupal\gov_search\Controller\SearchController::class)->api(Request::create('/api/gov/search', 'GET', ['q' => 'trash pickup']))->getContent(), TRUE);
$ok(($res['results'][0]['title'] ?? '') === 'Solid waste collection', 'search API uses synonyms');
$ok(Synonyms::rewrite('garbage', Synonyms::parse('garbage = solid waste')) === 'solid waste', 'synonym parser');

// 9. Structured data.
$schema = gov_seo_node_schema($e1, 'https://example.org/e');
$ok(($schema['@type'] ?? '') === 'Event' && !empty($schema['startDate']), 'Event JSON-LD');

// 10. Workflow covers gov types.
$wf = \Drupal\workflows\Entity\Workflow::load('gov_editorial');
$ok($wf && $wf->getTypePlugin()->appliesToEntityTypeAndBundle('node', 'gov_event') && !$wf->getTypePlugin()->appliesToEntityTypeAndBundle('node', 'gov_alert'), 'editorial workflow on gov types');

// 11. Switching a feature off.
$validator = \Drupal::service('gov_core.uninstall_validator');
$ok($validator->validate('gov_events') !== [], 'cannot switch off a feature that has content');
$ok($validator->validate('gov_faq') === [], 'empty feature can be switched off');
\Drupal::service('module_installer')->uninstall(['gov_faq']);
$etm->getStorage('node_type')->resetCache();
$ok(!$etm->getStorage('node_type')->load('gov_faq') && !\Drupal\views\Views::getView('gov_faq'), 'switching off removes the content type and its listing');
\Drupal::service('module_installer')->install(['gov_faq']);
$ok((bool) $etm->getStorage('node_type')->load('gov_faq'), 'switching on again recreates it');


// Locale queues a translation import batch when features switch on; a CLI
// test has no batch runner, so drop it before submitting forms.
$pending_batch = &batch_get();
$pending_batch = [];

// Forms: definition, validation, stored entry, email.
\Drupal::configFactory()->getEditable('system.mail')->set('interface.default', 'test_mail_collector')->save();
\Drupal::state()->set('system.test_mail_collector', []);
$form = Node::create(['type' => 'gov_form', 'title' => 'Report a streetlight', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "text | Your name | required\nemail | Email | required\nselect | Problem | required | Out, Flickering", 'field_form_recipients' => 'works@city.test']);
$form->save();
$fs = new \Drupal\Core\Form\FormState();
$fs->setValues(['fields' => ['your_name' => 'Ana', 'email' => 'bad', 'problem' => 'Out']]);
\Drupal::formBuilder()->submitForm(\Drupal\gov_forms\Form\GovForm::class, $fs, $form);
$ok(isset($fs->getErrors()['fields][email']), 'form rejects bad email');
$fs = new \Drupal\Core\Form\FormState();
$fs->setValues(['fields' => ['your_name' => 'Ana', 'email' => 'ana@example.com', 'problem' => 'Out']]);
$fs->setUserInput(['started' => (string) (time() - 60), 'website' => '']);
\Drupal::formBuilder()->submitForm(\Drupal\gov_forms\Form\GovForm::class, $fs, $form);
$entries = $etm->getStorage('node')->loadByProperties(['type' => 'gov_form_entry']);
$entry = reset($entries);
$ok($entry && !$entry->isPublished() && str_contains((string) $entry->get('field_form_entry_data')->value, 'Problem: Out'), 'form entry stored unpublished');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count($mails) === 1 && $mails[0]['to'] === 'works@city.test', 'form emails recipients');

// Analytics: nothing without an ID, GA4 + consent banner with one.
$att = [];
gov_analytics_page_attachments($att);
$ok(empty($att['#attached']), 'no analytics without an ID');
\Drupal::configFactory()->getEditable('gov_analytics.settings')->set('ga4', 'G-TEST1234')->save();
$att = [];
gov_analytics_page_attachments($att);
$heads = json_encode($att['#attached']['html_head'] ?? []);
$ok(str_contains($heads, "analytics_storage:'denied'") && str_contains($heads, 'G-TEST1234') && in_array('gov_analytics/consent', $att['#attached']['library'] ?? [], TRUE), 'GA4 with consent mode');
$ok(gov_analytics_clean_id('g-abc123') === 'G-ABC123' && gov_analytics_clean_id('UA-1') === '', 'GA4 id validation');

// Portal: members-only content is hidden from anonymous visitors and listings.
$secret = Node::create(['type' => 'gov_news', 'title' => 'Members briefing', 'status' => 1, 'moderation_state' => 'published', 'field_gov_members_only' => 1]);
$secret->save();
$anon = \Drupal\user\Entity\User::getAnonymousUser();
$ok(!$secret->access('view', $anon), 'members-only hidden from anonymous');
$member = \Drupal\user\Entity\User::create(['name' => 'member', 'status' => 1, 'roles' => ['gov_member']]);
$member->save();
$ok($secret->access('view', $member), 'members can view members-only');
$switcher = \Drupal::service('account_switcher');
$switcher->switchTo($anon);
$visible = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('type', 'gov_news')->execute();
$switcher->switchBack();
$ok(!in_array($secret->id(), $visible, TRUE) && !in_array((string) $secret->id(), $visible, TRUE), 'members-only left out of anonymous queries');
file_put_contents('public://board-packet.txt', 'packet');
$packetFile = \Drupal\file\Entity\File::create(['uri' => 'public://board-packet.txt', 'status' => 1]);
$packetFile->save();
$packetDoc = Node::create(['type' => 'gov_document', 'title' => 'Board packet file', 'status' => 1, 'moderation_state' => 'published', 'field_document_file' => $packetFile->id(), 'field_gov_members_only' => 1]);
$packetDoc->save();
$packetFile = $etm->getStorage('file')->loadUnchanged($packetFile->id());
$ok(str_starts_with($packetFile->getFileUri(), 'private://gov_portal/') && !file_exists('public://board-packet.txt'), 'file of members-only content is private');
$ok(!$packetFile->access('download', $anon) && $packetFile->access('download', $member), 'only members can download it');
$packetDoc->delete();


// Company features.
foreach (['gov_project', 'gov_testimonial', 'gov_plan'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "company type $bundle");
}
$ok((bool) \Drupal\views\Views::getView('gov_project'), 'projects listing');
$quote = Node::create(['type' => 'gov_testimonial', 'title' => 'Quote', 'status' => 1, 'moderation_state' => 'published', 'field_testimonial_person' => 'Ana']);
$quote->save();
$ok(!Node::load($quote->id())->isPublished(), 'testimonial without consent stays unpublished');
$quote2 = Node::create(['type' => 'gov_testimonial', 'title' => 'Quote 2', 'status' => 1, 'moderation_state' => 'published', 'field_testimonial_person' => 'Ben', 'field_testimonial_consent' => 1]);
$quote2->save();
$ok(Node::load($quote2->id())->isPublished(), 'testimonial with consent can be published');

// Newsletter: double opt-in with signed links.
\Drupal::state()->set('system.test_mail_collector', []);
$nl = \Drupal::service('gov_newsletter.manager');
$ok($nl->subscribe('x', ['news']) === 'email' && $nl->subscribe('a@b.gov', ['nope']) === 'lists', 'newsletter validation');
$ok($nl->subscribe('Ana@City.gov', ['news', 'events']) === '' && $nl->find('ana@city.gov')['status'] === 'pending', 'newsletter pending until confirmed');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count($mails) === 1 && str_contains(implode("\n", (array) $mails[0]['body']), '/newsletter/confirm'), 'confirm email sent');
$ok($nl->verify('confirm', 'ana@city.gov', \Drupal\gov_newsletter\Newsletter::token('confirm', 'ana@city.gov', 'wrong')) === FALSE, 'forged link rejected');
preg_match('/t=([a-f0-9]+)/', $nl->link('confirm', 'ana@city.gov'), $m);
$ctl = \Drupal::classResolver(\Drupal\gov_newsletter\Controller\NewsletterController::class);
$ctl->link('confirm', Request::create('/newsletter/confirm', 'GET', ['e' => 'ana@city.gov', 't' => $m[1]]));
$ok($nl->find('ana@city.gov')['status'] === 'confirmed', 'confirm link works');
try {
  $ctl->link('unsubscribe', Request::create('/newsletter/unsubscribe', 'GET', ['e' => 'ana@city.gov', 't' => 'bad']));
  $rejected = FALSE;
}
catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException) {
  $rejected = TRUE;
}
$ok($rejected && $nl->find('ana@city.gov')['status'] === 'confirmed', 'bad unsubscribe link rejected');
$api = \Drupal\gov_newsletter\Controller\ApiController::create(\Drupal::getContainer());
$res = $api->subscribe(Request::create('/api/gov/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'lee@city.gov', 'lists' => ['news']])));
$ok($res->getStatusCode() === 422 && str_contains((string) $res->getContent(), 'consent_required'), 'API sign-up needs consent');
$res = $api->subscribe(Request::create('/api/gov/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'lee@city.gov', 'lists' => ['news'], 'consent' => '1'])));
$ok($res->getStatusCode() === 201 && ($nl->find('lee@city.gov')['status'] ?? '') === 'pending', 'API sign-up stored as pending');

// Multilingual.
$ok((bool) \Drupal\language\Entity\ConfigurableLanguage::load('es'), 'Spanish added');
$ok(\Drupal::service('content_translation.manager')->isEnabled('node', 'gov_event'), 'events translatable');
$ok(\Drupal\field\Entity\FieldConfig::loadByName('node', 'gov_event', 'field_event_location')->isTranslatable() && !\Drupal\field\Entity\FieldConfig::loadByName('node', 'gov_event', 'field_event_start')->isTranslatable(), 'text translated, dates shared');

// SSO: button only once configured; claims checks.
$fs = new \Drupal\Core\Form\FormState();
$login = \Drupal::formBuilder()->buildForm('Drupal\user\Form\UserLoginForm', $fs);
$ok(!isset($login['gov_sso']), 'no SSO button until configured');
\Drupal::configFactory()->getEditable('gov_sso.settings')->set('issuer', 'https://idp.test')->set('client_id', 'c')->set('client_secret', 's')->save();
$fs = new \Drupal\Core\Form\FormState();
$login = \Drupal::formBuilder()->buildForm('Drupal\user\Form\UserLoginForm', $fs);
$ok(isset($login['gov_sso']), 'SSO button on login form');
$now = time();
$ok(\Drupal\gov_sso\Oidc::check_claims(['iss' => 'https://idp.test', 'aud' => 'c', 'exp' => $now + 60, 'nonce' => 'n', 'sub' => '1'], 'https://idp.test/', 'c', 'n', $now) === [], 'valid claims accepted');
$ok(in_array('nonce', \Drupal\gov_sso\Oidc::check_claims(['iss' => 'https://idp.test', 'aud' => 'c', 'exp' => $now + 60, 'nonce' => 'x', 'sub' => '1'], 'https://idp.test', 'c', 'n', $now), TRUE), 'nonce mismatch rejected');
$res = \Drupal::service('http_kernel')->handle(Request::create('/sso/callback', 'GET', ['state' => 'forged', 'code' => 'x']));
$ok($res->getStatusCode() === 302 && str_contains((string) $res->headers->get('Location'), '/user/login'), 'forged SSO callback refused');

// City features from closed RFPs: facilities, programs, boards, giving, history, slides.
foreach (['gov_facility', 'gov_program', 'gov_board', 'gov_campaign', 'gov_milestone', 'gov_slide'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "city type $bundle");
}

// Forms: routing by answer, limits, drafts of other content, JSON API.
\Drupal::state()->set('system.test_mail_collector', []);
$req = Node::create(['type' => 'gov_form', 'title' => 'Service request', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Your name | required\nselect | Problem | required | Pothole, Streetlight\ntextarea | Details",
  'field_form_recipients' => 'clerk@city.test', 'field_form_routing' => "Pothole = roads@city.test\nStreetlight = power@city.test"]);
$req->save();
$r = \Drupal\gov_forms\Processor::process($req, ['your_name' => 'Ana', 'problem' => 'Pothole', 'details' => 'Main St']);
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok($r['ok'] && count($mails) === 1 && $mails[0]['to'] === 'roads@city.test', 'service request routed to the right department');
$class = Node::create(['type' => 'gov_form', 'title' => 'Swim class', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Your name | required", 'field_form_limit' => 1, 'field_form_full' => 'Class is full.']);
$class->save();
$ok(\Drupal\gov_forms\Processor::process($class, ['your_name' => 'A'])['ok'], 'first registration accepted');
$r2 = \Drupal\gov_forms\Processor::process($class, ['your_name' => 'B']);
$ok(!$r2['ok'] && ($r2['errors']['form'] ?? '') === 'Class is full.', 'registration closes when full');
$suggest = Node::create(['type' => 'gov_form', 'title' => 'Suggest an event', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Event title | required\ntextarea | Description", 'field_form_creates' => 'gov_event']);
$suggest->save();
\Drupal\gov_forms\Processor::process($suggest, ['event_title' => 'Farmers market', 'description' => 'Saturdays']);
$drafts = $etm->getStorage('node')->loadByProperties(['type' => 'gov_event', 'title' => 'Farmers market']);
$draft = reset($drafts);
$ok($draft && !$draft->isPublished(), 'suggested event saved as unpublished draft');
$fapi = \Drupal::classResolver(\Drupal\gov_forms\Controller\ApiController::class);
$res = $fapi->handle($req, Request::create('/api/gov/forms/' . $req->id(), 'GET'));
$json = json_decode((string) $res->getContent(), TRUE);
$ok(count($json['fields'] ?? []) === 3 && $json['full'] === FALSE, 'forms API lists fields');
$res = $fapi->handle($req, Request::create('/api/gov/forms/' . $req->id(), 'POST', [], [], [], [], json_encode(['values' => ['your_name' => 'Ben']])));
$ok($res->getStatusCode() === 422, 'forms API validates');
$res = $fapi->handle($req, Request::create('/api/gov/forms/' . $req->id(), 'POST', [], [], [], [], json_encode(['values' => ['your_name' => 'Ben', 'problem' => 'Streetlight']])));
$ok($res->getStatusCode() === 201, 'forms API accepts a valid submission');

// Unpublish on a date.
$old = Node::create(['type' => 'gov_news', 'title' => 'Old notice', 'status' => 1, 'moderation_state' => 'published']);
$old->save();
gov_workflow_set_expiry((int) $old->id(), date('Y-m-d', strtotime('-1 day')));
$ok(gov_workflow_expire() >= 1 && !Node::load($old->id())->isPublished(), 'expired content unpublished');

// Redirect API and search log.
$res = \Drupal::classResolver(\Drupal\gov_redirects\Controller\RedirectApi::class)->lookup(Request::create('/api/gov/redirect', 'GET', ['path' => '/Departments/Parks.aspx']));
$ok($res->getStatusCode() === 200 && (json_decode((string) $res->getContent(), TRUE)['target'] ?? '') === '/departments/parks', 'redirect API finds old address');
gov_search_log('Zebra Crossing Paint', 0);
gov_search_log('zebra crossing paint', 0);
$row = \Drupal::database()->select('gov_search_log', 'l')->fields('l')->condition('query', 'zebra crossing paint')->execute()->fetchAssoc();
$ok($row && (int) $row['n'] === 2, 'search words are counted');

// Publishing news emails confirmed subscribers of that topic.
\Drupal::configFactory()->getEditable('gov_newsletter.settings')->set('send', TRUE)->save();
\Drupal::state()->set('system.test_mail_collector', []);
$fresh = Node::create(['type' => 'gov_news', 'title' => 'Road closed', 'status' => 1, 'moderation_state' => 'published']);
$fresh->save();
$fresh->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'announce'));
$ok(count($mails) === 1 && $mails[0]['to'] === 'ana@city.gov' && str_contains(implode("\n", (array) $mails[0]['body']), '/newsletter/unsubscribe'), 'published news emailed once, with unsubscribe link');

// Social, giving, slides, translate.
$ok(count(\Drupal\gov_social\Share::links('https://city.test/a', 'A')) === 5, 'share links');
$view = $etm->getViewBuilder('node')->view(Node::load($fresh->id()), 'full');
$view = \Drupal::service('renderer')->renderInIsolation($view);
$ok(str_contains((string) $view, 'facebook.com/sharer'), 'share links on pages');
$ok(gov_donations_progress(1000, 250) === 25 && gov_donations_progress(0, 5) === 0, 'giving progress');
$theme = \Drupal::config('system.theme')->get('default');
$ok((bool) \Drupal\block\Entity\Block::load($theme . '_gov_slides') && (bool) \Drupal\block\Entity\Block::load($theme . '_gov_social_profiles'), 'slides and social blocks placed');
$tb = \Drupal::service('plugin.manager.block')->createInstance('gov_translate', []);
$ok(isset($tb->build()['button']), 'translate button');

// Round 3: attachments, tracked requests, bookings, department calendars, media, business, figures,
// quick links, accessibility report, llms.txt, pure helpers, demo files.
foreach (['gov_album', 'gov_business', 'gov_stat', 'gov_booking', 'gov_sponsor', 'page'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "node type $bundle exists");
}
$ok(!$etm->getStorage('node_type')->load('gov_degree'), 'no university types in the city template');
$ok((bool) $etm->getStorage('field_config')->load('node.gov_event.field_event_department'), 'department calendar field');
$ok((bool) $etm->getStorage('field_config')->load('node.gov_facility.field_facility_tour_url'), 'virtual tour field');
$ok((bool) $etm->getStorage('field_config')->load('node.page.field_page_form'), 'page form field');

$ref = \Drupal\gov_forms\Spec::ref(77, 'x');
$ok(\Drupal\gov_forms\Spec::ref_id($ref, 'x') === 77 && \Drupal\gov_forms\Spec::ref_id($ref, 'y') === 0, 'reference numbers');
$ok(\Drupal\gov_forms\Spec::overlaps('2030-01-01T10:00', '2030-01-01T12:00', [['2030-01-01T11:00', '']]), 'booking overlap');
$ok(str_contains(\Drupal\gov_core\Llms::build(['name' => 'A', 'description' => '', 'url' => 'https://a/'], [], [['title' => 'T', 'url' => 'https://a/t']]), '- [T](https://a/t)'), 'llms builder');
$ok(\Drupal\gov_core\Importer::slug('/Departments/Parks.aspx') === 'parks', 'import slug');
$ok(\Drupal\gov_core\Demo::when('today+1', new \DateTimeImmutable('2030-01-01')) === '2030-01-02', 'relative demo dates');

\Drupal::state()->set('gov_forms.allow_local_files', TRUE);
\Drupal::state()->set('system.test_mail_collector', []);
$tmp = tempnam(sys_get_temp_dir(), 'gov');
file_put_contents($tmp, 'jpeg');
$tracked = Node::create(['type' => 'gov_form', 'title' => 'Report a concern', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "select | Problem | required | Pothole, Streetlight\nemail | Email | required\nfile | Photo", 'field_form_recipients' => 'clerk@city.gov', 'field_form_track' => 1]);
$tracked->save();
$bad = \Drupal\gov_forms\Processor::process($tracked, ['problem' => 'Pothole', 'email' => 'ana@example.com'], ['photo' => ['name' => 'x.exe', 'size' => 1, 'error' => 0, 'tmp_name' => $tmp]]);
$ok(!$bad['ok'] && isset($bad['errors']['photo']), 'bad attachment refused');
$r = \Drupal\gov_forms\Processor::process($tracked, ['problem' => 'Pothole', 'email' => 'ana@example.com'], ['photo' => ['name' => 'Hole on 5th.JPG', 'size' => 4, 'error' => 0, 'tmp_name' => $tmp]]);
$ok($r['ok'] && preg_match('/^\d+-[A-Z2-9]{4}$/', $r['ref']) === 1 && str_contains($r['message'], $r['ref']), 'tracked request gets a reference number');
$entry = Node::load((int) $r['ref']);
$ok($entry && $entry->get('field_form_entry_files')->count() === 1 && $entry->get('field_form_entry_files')->entity->getFilename() === 'Hole on 5th.JPG', 'attachment stored with the submission');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count(array_filter($mails, static fn($m) => $m['key'] === 'received' && $m['to'] === 'ana@example.com')) === 1, 'resident gets the reference number by email');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/gov/requests/' . $r['ref']));
$data = json_decode((string) $res->getContent(), TRUE);
$ok($res->getStatusCode() === 200 && ($data['label'] ?? '') === 'Received' && !str_contains((string) $res->getContent(), 'ana@'), 'status API without personal answers');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/gov/requests/' . ((int) $r['ref'] + 1) . '-AAAA'));
$ok($res->getStatusCode() === 404, 'wrong reference number not found');
\Drupal::state()->set('system.test_mail_collector', []);
$entry->set('field_form_entry_status', 'in_progress')->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'status'));
$ok(count($mails) === 1 && str_contains((string) $mails[0]['subject'], 'In progress'), 'resident hears about status change');
$res = \Drupal::service('http_kernel')->handle(Request::create('/request-status', 'GET', ['ref' => $r['ref']]));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'In progress'), 'request status page');

$facility = Node::create(['type' => 'gov_facility', 'title' => 'Lakeside Pavilion', 'status' => 1, 'moderation_state' => 'published']);
$facility->save();
$day = date('Y-m-d', strtotime('+10 days'));
Node::create(['type' => 'gov_booking', 'title' => 'Smith reunion', 'status' => 1, 'moderation_state' => 'published', 'field_booking_facility' => $facility->id(), 'field_booking_start' => $day . 'T10:00:00', 'field_booking_end' => $day . 'T14:00:00'])->save();
$bookingForm = Node::create(['type' => 'gov_form', 'title' => 'Reserve', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "text | Name | required\nemail | Email | required\ntext | Start | required\ntext | End", 'field_form_creates' => 'gov_booking']);
$bookingForm->save();
$clash = \Drupal\gov_forms\Processor::process($bookingForm, ['name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T13:00', 'end' => $day . 'T16:00'], [], (int) $facility->id());
$ok(!$clash['ok'] && isset($clash['errors']['start']), 'taken time refused');
$fine = \Drupal\gov_forms\Processor::process($bookingForm, ['name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T15:00', 'end' => $day . 'T18:00'], [], (int) $facility->id());
$ok($fine['ok'], 'free time accepted');
$pending = $etm->getStorage('node')->loadByProperties(['type' => 'gov_booking', 'title' => 'Lee party']);
$pending = reset($pending);
$ok($pending && !$pending->isPublished() && (int) $pending->get('field_booking_facility')->target_id === (int) $facility->id(), 'booking waits for staff, tied to the facility');
\Drupal::state()->set('system.test_mail_collector', []);
$pending->setPublished()->set('moderation_state', 'published')->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'approved'));
$ok(count($mails) === 1 && $mails[0]['to'] === 'lee@example.com' && str_contains(implode("\n", (array) $mails[0]['body']), 'Lakeside Pavilion'), 'booking confirmed by email');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/gov/facilities/' . $facility->id() . '/availability'));
$data = json_decode((string) $res->getContent(), TRUE);
$ok(count($data['busy'] ?? []) === 2 && !str_contains((string) $res->getContent(), 'Lee'), 'availability API: busy times only');
$ok(!$pending->access('view', new \Drupal\Core\Session\AnonymousUserSession()), 'bookings hidden from the public');
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view(Node::load($facility->id()), 'full'));
$ok(str_contains($html, 'Already booked'), 'facility page lists booked times');

$parks = Node::create(['type' => 'gov_department', 'title' => 'Parks', 'status' => 1, 'moderation_state' => 'published']);
$parks->save();
Node::create(['type' => 'gov_event', 'title' => 'Tree planting', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $day . 'T10:00:00', 'field_event_department' => $parks->id()])->save();
Node::create(['type' => 'gov_event', 'title' => 'Budget hearing', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $day . 'T18:00:00'])->save();
$res = \Drupal::service('http_kernel')->handle(Request::create('/events', 'GET', ['department' => $parks->id()]));
$ok(str_contains((string) $res->getContent(), 'Tree planting') && !str_contains((string) $res->getContent(), 'Budget hearing'), 'department calendar');
$res = \Drupal::service('http_kernel')->handle(Request::create('/events/calendar.ics', 'GET', ['department' => $parks->id()]));
$ok(str_contains((string) $res->getContent(), 'Tree planting') && !str_contains((string) $res->getContent(), 'Budget hearing'), 'department calendar file');

$story = Node::create(['type' => 'gov_album', 'title' => 'My SOIC years', 'status' => 1, 'moderation_state' => 'published', 'field_album_kind' => 'oral_history']);
$story->save();
$ok(!Node::load($story->id())->isPublished(), 'stories need consent');
$story = Node::load($story->id());
$story->set('field_album_consent', 1)->setPublished()->set('moderation_state', 'published')->save();
$ok(Node::load($story->id())->isPublished(), 'story published with consent');

Node::create(['type' => 'gov_stat', 'title' => 'residents', 'status' => 1, 'moderation_state' => 'published', 'field_stat_value' => '18,400'])->save();
$ok(str_contains((string) \Drupal::service('renderer')->renderInIsolation(gov_stats_build()), '18,400'), 'figures band');
$svc = Node::create(['type' => 'gov_service', 'title' => 'Pay a water bill', 'status' => 1, 'moderation_state' => 'published', 'field_service_icon' => 'pay']);
$svc->save();
$ql = (string) \Drupal::service('renderer')->renderInIsolation(gov_departments_quick_links_build());
$ok(str_contains($ql, 'Pay a water bill') && str_contains($ql, '<svg'), 'quick links with icons');
$ok((bool) \Drupal\block\Entity\Block::load($theme . '_gov_quick_links') && (bool) \Drupal\block\Entity\Block::load($theme . '_gov_stats'), 'quick links and figures blocks placed');

Node::create(['type' => 'page', 'title' => 'Broken image page', 'status' => 1, 'moderation_state' => 'published', 'field_gov_body' => ['value' => '<img src="a.jpg">', 'format' => 'basic_html']])->save();
$sum = gov_accessibility_scan_all();
$ok($sum['scanned'] > 5 && $sum['with_issues'] >= 1, 'whole-site accessibility scan');
$res = \Drupal::service('http_kernel')->handle(Request::create('/llms.txt'));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'Pay a water bill'), 'llms.txt lists services');

// City modules: capital projects, engagement, road closures, volunteering, address lookup, performance figures.
foreach (['gov_capital_project', 'gov_consultation', 'gov_closure', 'gov_opportunity', 'gov_zone'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "node type $bundle exists");
}
foreach (['target', 'trend', 'period', 'goal'] as $f) {
  $ok((bool) $etm->getStorage('field_config')->load('node.gov_stat.field_stat_' . $f), "performance field $f");
}
$ok(\Drupal\gov_lookup\Lookup::street('North Main Street') === 'n main st', 'street names normalized');
$ok(\Drupal\gov_lookup\Lookup::address('7B Oak Drive Apt 3') === [7, 'oak dr'], 'address split');
$rng = \Drupal\gov_lookup\Lookup::ranges("Main Street 100-499 even\nElm Avenue");
$ok(\Drupal\gov_lookup\Lookup::matches(120, 'main st', $rng) && !\Drupal\gov_lookup\Lookup::matches(121, 'main st', $rng) && \Drupal\gov_lookup\Lookup::matches(5, 'elm ave', $rng), 'house number ranges');
$zone = Node::create(['type' => 'gov_zone', 'title' => 'Zone Q', 'status' => 1, 'moderation_state' => 'published', 'field_zone_streets' => "Quarry Road 1-99 odd", 'field_zone_trash_day' => 'Friday', 'field_zone_district' => 'District 9']);
$zone->save();
$hit = gov_lookup('7 Quarry Rd');
$ok(count($hit) === 1 && $hit[0]['answers']['trash_day']['value'] === 'Friday' && !isset($hit[0]['answers']['streets']), 'address lookup finds the zone');
$ok(gov_lookup('8 Quarry Rd') === [], 'even house number not in an odd range');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/gov/lookup', 'GET', ['address' => '7 Quarry Road']));
$data = json_decode((string) $res->getContent(), TRUE);
$ok($res->getStatusCode() === 200 && ($data['results'][0]['answers']['district']['value'] ?? '') === 'District 9', 'lookup API');
$res = \Drupal::service('http_kernel')->handle(Request::create('/my-address', 'GET', ['address' => '7 Quarry Road']));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'District 9'), 'lookup page');
$ok(!$zone->access('view', new \Drupal\Core\Session\AnonymousUserSession()), 'zones are not public pages');
$ymd = static fn(string $m): string => date('Y-m-d', strtotime($m));
Node::create(['type' => 'gov_closure', 'title' => 'Quarry Rd closed', 'status' => 1, 'moderation_state' => 'published', 'field_closure_start' => $ymd('-2 days') . 'T07:00:00', 'field_closure_end' => $ymd('+5 days') . 'T18:00:00', 'field_closure_impact' => 'full'])->save();
Node::create(['type' => 'gov_closure', 'title' => 'Old bridge closure', 'status' => 1, 'moderation_state' => 'published', 'field_closure_start' => $ymd('-20 days') . 'T07:00:00', 'field_closure_end' => $ymd('-10 days') . 'T18:00:00', 'field_closure_impact' => 'lane'])->save();
$res = \Drupal::service('http_kernel')->handle(Request::create('/road-closures'));
$ok(str_contains((string) $res->getContent(), 'Quarry Rd closed') && !str_contains((string) $res->getContent(), 'Old bridge closure'), 'road closures list only current closures');
Node::create(['type' => 'gov_consultation', 'title' => 'Quarry plan comments', 'status' => 1, 'moderation_state' => 'published', 'field_consultation_closes' => $ymd('+30 days')])->save();
Node::create(['type' => 'gov_consultation', 'title' => 'Closed survey', 'status' => 1, 'moderation_state' => 'published', 'field_consultation_closes' => $ymd('-3 days')])->save();
$res = \Drupal::service('http_kernel')->handle(Request::create('/get-involved'));
$ok(str_contains((string) $res->getContent(), 'Quarry plan comments') && !str_contains((string) $res->getContent(), 'Closed survey'), 'get involved lists open consultations');
foreach (['/capital-projects', '/volunteer'] as $path) {
  $ok(\Drupal::service('http_kernel')->handle(Request::create($path))->getStatusCode() === 200, "$path listing");
}

// Demo file: the same file as WordPress.
[$demo, $errors] = \Drupal\gov_core\Demo::parse((string) file_get_contents(\Drupal::service('extension.list.module')->getPath('gov_core') . '/demo/riverton.json'));
$ok($errors === [], 'demo file is valid');
$result = \Drupal\gov_core\DemoImport::run($demo);
$ok($result['skipped'] === [] && \Drupal::config('system.site')->get('name') === 'City of Riverton', 'demo content created: ' . implode('; ', $result['skipped']));
$market = Node::load($result['ids']['winter-farmers-market']);
$ok($market && (int) $market->get('field_event_department')->target_id === $result['ids']['parks-recreation'], 'demo references resolved');
$ok($market && $market->get('path')->alias === '/events/winter-farmers-market', 'demo addresses match WordPress');
$page = Node::load($result['ids']['report-a-concern']);
$ok($page && (int) $page->get('field_page_form')->target_id === $result['ids']['report-a-concern-form'], 'page shows its form');
$res = \Drupal::service('http_kernel')->handle(Request::create('/report-a-concern'));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'Type of problem'), 'form shown on the page');
$lookup = json_decode((string) \Drupal::classResolver(\Drupal\gov_core\Controller\PageLookupController::class)->lookup(Request::create('/api/gov/page', 'GET', ['path' => '/report-a-concern']))->getContent(), TRUE);
$ok(($lookup['nid'] ?? 0) === $result['ids']['report-a-concern'] && ($lookup['type'] ?? '') === 'page', 'page lookup API finds a page by its address');
$missing = \Drupal::classResolver(\Drupal\gov_core\Controller\PageLookupController::class)->lookup(Request::create('/api/gov/page', 'GET', ['path' => '/no-such-page']));
$ok($missing->getStatusCode() === 404, 'page lookup API answers 404 for unknown addresses');
$qlApi = json_decode((string) \Drupal::classResolver(\Drupal\gov_departments\Controller\QuickLinksController::class)->links()->getContent(), TRUE);
$ok(($qlApi['links'][1]['label'] ?? '') === 'Report a concern' && ($qlApi['links'][1]['url'] ?? '') === '/report-a-concern/', 'quick links API serves the demo file list');
$ok(gov_lookup('120 Main Street')[0]['answers']['trash_day']['value'] === 'Tuesday', 'demo zones answer the lookup');
$cip = Node::load($result['ids']['riverside-park-playground-renewal'] ?? 0);
$ok($cip && $cip->get('field_capital_project_status')->value === 'construction' && $cip->get('field_project_type')->entity?->label() === 'Parks', 'demo capital project');
$again = \Drupal\gov_core\DemoImport::run($demo);
$ok($again['ids'] === $result['ids'], 'demo runs again without duplicates');
$ok(\Drupal\gov_core\DemoImport::remove() === count($result['ids']), 'demo content removed');
$portalDemo = \Drupal\gov_core\DemoImport::run(['site' => [], 'items' => [['type' => 'gov_document', 'title' => 'Board packet', 'slug' => 'board-packet', 'fields' => ['members_only' => '1']]]]);
$packet = Node::load($portalDemo['ids']['board-packet'] ?? 0);
$ok($packet && $packet->hasField('field_gov_members_only') && (bool) $packet->get('field_gov_members_only')->value, 'demo file can mark board-portal documents members-only');
\Drupal\gov_core\DemoImport::remove();

// Admin experience: roles, Field UI, admin theme, interface translation.
$mh = \Drupal::moduleHandler();
foreach (['field_ui', 'views_ui', 'toolbar', 'menu_ui', 'locale'] as $m) {
  $ok($mh->moduleExists($m), "$m is on");
}
$ok(\Drupal::config('system.theme')->get('admin') === 'default_admin', 'admin theme set');
$editor = \Drupal\user\Entity\Role::load('content_editor');
$ok($editor && $editor->hasPermission('create gov_news content') && $editor->hasPermission('edit any gov_news content'), 'content editor can create and edit gov_news');
$ok(\Drupal\user\Entity\Role::load('administrator') !== NULL, 'administrator role exists');
$author = \Drupal\user\Entity\Role::load('gov_author');
$ok($author && $author->hasPermission('create gov_news content') && !$author->hasPermission('edit any gov_news content'), 'department author creates but edits only own gov_news');
$ok(\Drupal::entityTypeManager()->getStorage('image_style')->load('thumbnail') !== NULL, 'image preview style exists');

// Designs: one theme setting picks the look; every design is in designs.css.
$theme_path = \Drupal::service('extension.list.theme')->getPath('gov_base');
$designs_css = (string) file_get_contents(DRUPAL_ROOT . '/' . $theme_path . '/css/designs.css');
foreach (['civic-clear', 'destination', 'institutional', 'business-hub'] as $d) {
  $ok(str_contains($designs_css, '[data-design="' . $d . '"]'), "design $d in designs.css");
}
$ok(in_array((string) \Drupal::config('gov_base.settings')->get('design'), ['civic-clear', 'destination', 'institutional', 'business-hub'], TRUE), 'a design is chosen');
$vars = ['html_attributes' => new \Drupal\Core\Template\Attribute()];

if (!function_exists('gov_base_preprocess_html')) {
  require_once DRUPAL_ROOT . '/' . $theme_path . '/gov_base.theme';
}
gov_base_preprocess_html($vars);
$ok(in_array((string) $vars['html_attributes']['data-design'], ['civic-clear', 'destination', 'institutional', 'business-hub'], TRUE), 'page carries data-design');

// Automatic SEO, alt text drafts and speed.
$ok(\Drupal\gov_media\AltText::fromFilename('city-hall-at-sunset.jpg') === 'City hall at sunset', 'alt draft from a file name');
$ok(\Drupal\gov_media\AltText::fromFilename('IMG_4821.jpg') === '' && \Drupal\gov_media\AltText::fromFilename('PXL_20261220_101530.jpg') === '', 'no alt draft from camera names');
$ok(mb_strlen(\Drupal\gov_seo\AutoMeta::clip(str_repeat('word ', 60))) <= 155, 'descriptions are cut at 155 characters');
$perf = \Drupal::config('system.performance');
$ok($perf->get('css.preprocess') && $perf->get('js.preprocess') && (int) $perf->get('cache.page.max_age') > 0, 'aggregation and page cache on');
$ok(\Drupal::moduleHandler()->moduleExists('page_cache') && \Drupal::moduleHandler()->moduleExists('big_pipe'), 'page cache and BigPipe on');
foreach (\Drupal::entityTypeManager()->getStorage('image_style')->loadMultiple() as $style) {
  $webp = FALSE;
  foreach ($style->getEffects() as $effect) {
    $webp = $webp || $effect->getPluginId() === 'image_convert';
  }
  $ok($webp, 'image style ' . $style->id() . ' saves WebP');
}
if (\Drupal\gov_seo\ShareImage::supported()) {
  $share = \Drupal\gov_seo\ShareImage::url('Budget hearing on February 12', 'Meeting');
  $real = \Drupal::service('file_system')->realpath('public://gov-share/' . basename(parse_url($share, PHP_URL_PATH)));
  $size = $real ? getimagesize($real) : [0, 0];
  $ok($size[0] === 1200 && $size[1] === 630, 'share image is 1200 by 630');
}
$sitemap = (new \Drupal\gov_seo\Controller\SitemapController())->build();
$ok(str_contains((string) $sitemap->getContent(), '<urlset'), 'sitemap.xml builds');

echo "$checks checks, $failures failures\n";
if ($failures) {
  throw new \RuntimeException("$failures smoke check(s) failed.");
}
