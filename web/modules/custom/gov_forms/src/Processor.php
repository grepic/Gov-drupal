<?php

declare(strict_types=1);

namespace Drupal\gov_forms;

use Drupal\node\NodeInterface;

/**
 * Handles one submission of a gov_form: validation, the place limit, storage,
 * routing to the right department and drafts suggested by the public.
 * Used by the page form and the JSON API.
 */
final class Processor {

  /**
   * Field value of the form node, or ''.
   */
  private static function value(NodeInterface $form, string $key): string {
    $name = 'field_form_' . $key;
    return $form->hasField($name) ? trim((string) $form->get($name)->value) : '';
  }

  public static function fields(NodeInterface $form): array {
    return Spec::parse(self::value($form, 'spec'));
  }

  public static function count(NodeInterface $form): int {
    return (int) \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'gov_form_entry')->condition('field_form_entry_form', $form->id())->count()->execute();
  }

  public static function isFull(NodeInterface $form): bool {
    $limit = (int) self::value($form, 'limit');
    return $limit > 0 && self::count($form) >= $limit;
  }

  public static function fullMessage(NodeInterface $form): string {
    return self::value($form, 'full') ?: (string) t('Sorry, there are no places left.');
  }

  public static function successMessage(NodeInterface $form): string {
    return self::value($form, 'success') ?: (string) t('Thank you. We have received your form.');
  }

  /**
   * @return array{ok:bool,errors:array<string,string>,values:array<string,mixed>,message:string}
   */
  public static function process(NodeInterface $form, array $raw): array {
    $fields = self::fields($form);
    [$values, $errors] = Spec::validate($fields, $raw);
    if ($errors) {
      return ['ok' => FALSE, 'errors' => $errors, 'values' => $values, 'message' => ''];
    }
    if (self::isFull($form)) {
      return ['ok' => FALSE, 'errors' => ['form' => self::fullMessage($form)], 'values' => $values, 'message' => ''];
    }
    $lines = [];
    foreach ($fields as $f) {
      $lines[] = $f['label'] . ': ' . ($values[$f['name']] ?? '');
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $entry = $storage->create([
      'type' => 'gov_form_entry',
      'title' => mb_substr($form->label() . ' – ' . date('Y-m-d H:i'), 0, 255),
      'status' => 0,
      'uid' => 0,
      'field_form_entry_form' => $form->id(),
      'field_form_entry_status' => 'new',
      'field_form_entry_data' => implode("\n", $lines),
    ]);
    if ($entry->hasField('moderation_state')) {
      $entry->set('moderation_state', 'draft');
    }
    $entry->save();

    $bundle = self::value($form, 'creates');
    if ($bundle !== '' && \Drupal::entityTypeManager()->getStorage('node_type')->load($bundle)) {
      $short = preg_replace('/^gov_/', '', $bundle);
      $definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', $bundle);
      $keys = [];
      foreach (array_keys($definitions) as $name) {
        if (str_starts_with($name, 'field_' . $short . '_')) {
          $keys[] = substr($name, strlen('field_' . $short . '_'));
        }
      }
      $draft = Spec::draft($fields, $values, $keys);
      if ($draft['title'] !== '') {
        $node = $storage->create(['type' => $bundle, 'title' => $draft['title'], 'status' => 0, 'uid' => 0]);
        if ($node->hasField('field_gov_body') && $draft['body'] !== '') {
          $node->set('field_gov_body', ['value' => nl2br(htmlspecialchars($draft['body'])), 'format' => 'basic_html']);
        }
        foreach ($draft['fields'] as $k => $v) {
          $name = 'field_' . $short . '_' . $k;
          if ($node->hasField($name)) {
            $type = $definitions[$name]->getType();
            if ($type === 'datetime') {
              $v = str_contains($v, 'T') || strlen($v) > 10 ? str_replace(' ', 'T', substr($v, 0, 16)) . ':00' : $v;
            }
            $node->set($name, $type === 'link' ? ['uri' => $v] : $v);
          }
        }
        if ($node->hasField('moderation_state')) {
          $node->set('moderation_state', 'review');
        }
        $node->save();
      }
    }

    $to = Spec::route(self::value($form, 'routing'), $values, self::value($form, 'recipients'));
    if ($to) {
      $lines[] = '';
      $lines[] = $entry->toUrl('edit-form', ['absolute' => TRUE])->toString();
      \Drupal::service('plugin.manager.mail')->mail('gov_forms', 'submission', implode(', ', $to), \Drupal::languageManager()->getDefaultLanguage()->getId(), ['form' => $form->label(), 'lines' => $lines]);
    }
    \Drupal::moduleHandler()->invokeAll('gov_forms_submitted', [$form, $values]);
    return ['ok' => TRUE, 'errors' => [], 'values' => [], 'message' => self::successMessage($form)];
  }

}
