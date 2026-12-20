<?php

declare(strict_types=1);

namespace Drupal\gov_forms\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\gov_forms\Processor;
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
    if (Processor::isFull($node)) {
      return ['full' => ['#markup' => '<div class="gov-form-full" role="status"><p>' . htmlspecialchars(Processor::fullMessage($node)) . '</p></div>'], '#cache' => ['max-age' => 0]];
    }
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
      $result = Processor::process($node, (array) $form_state->getValue('fields'));
      if (!$result['ok']) {
        $this->messenger()->addError(implode(' ', $result['errors']));
        return;
      }
    }
    $msg = $node ? trim((string) $node->get('field_form_success')->value) : '';
    $this->messenger()->addStatus($msg !== '' ? $msg : $this->t('Thank you. We have received your form.'));
    if ($node) {
      $form_state->setRedirectUrl($node->toUrl());
    }
  }

}
