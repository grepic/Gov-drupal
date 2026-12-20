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

echo "$checks checks, $failures failures\n";
if ($failures) {
  throw new \RuntimeException("$failures smoke check(s) failed.");
}
