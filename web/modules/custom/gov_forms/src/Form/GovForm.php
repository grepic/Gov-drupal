<?php

declare(strict_types=1);

namespace Drupal\gov_forms\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\gov_forms\Spec;
use Drupal\node\NodeInterface;

/**
 * Renders a gov_form node's field definitions as a Drupal form.
 */
final class GovForm extends FormBase {

  public function getFormId(): string {
    return 'gov_forms_fill';
  }

  public static function title(NodeInterface $node): string {
    return (string) $node->label();
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    if (!$node || $node->bundle() !== 'gov_form') {
      return $form;
    }
    $form_state->set('gov_form', $node->id());
    $map = ['text' => 'textfield', 'email' => 'email', 'tel' => 'tel', 'number' => 'number', 'date' => 'date', 'textarea' => 'textarea', 'select' => 'select', 'radio' => 'radios', 'checkbox' => 'checkbox'];
    $form['#attributes']['novalidate'] = 'novalidate';
    $form['fields'] = ['#tree' => TRUE];
    foreach (Spec::parse((string) $node->get('field_form_spec')->value) as $f) {
      $el = ['#type' => $map[$f['type']], '#title' => $f['label'], '#required' => $f['required']];
      if ($f['options']) {
        $el['#options'] = array_combine($f['options'], $f['options']);
        if ($f['type'] === 'select') {
          $el['#empty_option'] = $this->t('- Choose -');
        }
      }
      $form['fields'][$f['name']] = $el;
    }
    // Spam traps: a hidden field that must stay empty and a minimum fill-in time.
    $form['website'] = ['#type' => 'textfield', '#title' => 'Website', '#attributes' => ['autocomplete' => 'off', 'tabindex' => '-1'], '#wrapper_attributes' => ['class' => ['visually-hidden'], 'aria-hidden' => 'true']];
    $form['started'] = ['#type' => 'hidden', '#value' => (string) \Drupal::time()->getRequestTime()];
    $form['actions'] = ['#type' => 'actions', 'submit' => ['#type' => 'submit', '#value' => $this->t('Send')]];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  private function node(FormStateInterface $form_state): ?NodeInterface {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('gov_form'));
    return $node instanceof NodeInterface ? $node : NULL;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $node = $this->node($form_state);
    if (!$node) {
      return;
    }
    [, $errors] = Spec::validate(Spec::parse((string) $node->get('field_form_spec')->value), (array) $form_state->getValue('fields'));
    foreach ($errors as $name => $msg) {
      $form_state->setErrorByName('fields][' . $name, $msg);
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $node = $this->node($form_state);
    $input = $form_state->getUserInput();
    $spam = trim((string) ($input['website'] ?? '')) !== '' || (\Drupal::time()->getRequestTime() - (int) ($input['started'] ?? 0)) < 3;
    if ($node && !$spam) {
      $fields = Spec::parse((string) $node->get('field_form_spec')->value);
      [$values] = Spec::validate($fields, (array) $form_state->getValue('fields'));
      $lines = [];
      foreach ($fields as $f) {
        $lines[] = $f['label'] . ': ' . ($values[$f['name']] ?? '');
      }
      $entry = \Drupal::entityTypeManager()->getStorage('node')->create([
        'type' => 'gov_form_entry',
        'title' => mb_substr($node->label() . ' – ' . date('Y-m-d H:i'), 0, 255),
        'status' => 0,
        'uid' => 0,
        'field_form_entry_form' => $node->id(),
        'field_form_entry_status' => 'new',
        'field_form_entry_data' => implode("\n", $lines),
      ]);
      if ($entry->hasField('moderation_state')) {
        $entry->set('moderation_state', 'draft');
      }
      $entry->save();
      $to = array_filter(array_map('trim', explode(',', (string) $node->get('field_form_recipients')->value)), static fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
      if ($to) {
        $lines[] = '';
        $lines[] = $entry->toUrl('edit-form', ['absolute' => TRUE])->toString();
        \Drupal::service('plugin.manager.mail')->mail('gov_forms', 'submission', implode(', ', $to), \Drupal::languageManager()->getDefaultLanguage()->getId(), ['form' => $node->label(), 'lines' => $lines]);
      }
    }
    $msg = $node ? trim((string) $node->get('field_form_success')->value) : '';
    $this->messenger()->addStatus($msg !== '' ? $msg : $this->t('Thank you. We have received your form.'));
    if ($node) {
      $form_state->setRedirectUrl($node->toUrl());
    }
  }

}
