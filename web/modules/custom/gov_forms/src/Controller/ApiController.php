<?php

declare(strict_types=1);

namespace Drupal\gov_forms\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\gov_forms\Processor;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /api/gov/forms/{node}: the form's fields. POST: {"values": {...}} submits.
 */
final class ApiController extends ControllerBase {

  public function handle(NodeInterface $node, Request $request): JsonResponse {
    if ($node->bundle() !== 'gov_form') {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'not_found']], 404);
    }
    if ($request->getMethod() !== 'POST') {
      return new JsonResponse([
        'id' => (int) $node->id(),
        'title' => $node->label(),
        'intro' => trim(strip_tags((string) ($node->hasField('field_gov_summary') ? $node->get('field_gov_summary')->value : ''))),
        'fields' => Processor::fields($node),
        'full' => Processor::isFull($node),
      ]);
    }
    $flood = \Drupal::flood();
    if (!$flood->isAllowed('gov_forms.api', 20, 3600)) {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'too_many']], 429);
    }
    $flood->register('gov_forms.api', 3600);
    $data = json_decode((string) $request->getContent(), TRUE);
    $data = is_array($data) ? $data : [];
    if (trim((string) ($data['website'] ?? '')) !== '') {
      return new JsonResponse(['ok' => TRUE, 'errors' => []], 201);
    }
    $result = Processor::process($node, is_array($data['values'] ?? NULL) ? $data['values'] : []);
    return new JsonResponse(['ok' => $result['ok'], 'errors' => $result['errors'], 'message' => $result['message']], $result['ok'] ? 201 : 422);
  }

}
