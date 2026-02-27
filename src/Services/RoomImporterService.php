<?php

namespace Drupal\dpr_hotel_booking\Services;

use Drupal\dpr_hotel_booking\Services\SynxisApiService;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\paragraphs\Entity\Paragraph;

class RoomImporterService {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected SynxisApiService $api
  ) {}

  public function syncRooms(): bool {
    $data = $this->api->getRooms();
    if (empty($data['roomList'])) {
      return false;
    }

    $nodeStorage = $this->entityTypeManager->getStorage('node');

    foreach ($data['roomList'] as $room) {
      $existing = $nodeStorage->loadByProperties([
        'type' => 'hotel_rooms',
        'field_room_code' => $room['Code'],
        'field_hotel_id' => $room['Details']['Hotel']['Id'],
      ]);

      $node = $existing ? reset($existing) : $nodeStorage->create([
        'type' => 'hotel_rooms',
        'title' => $room['Name'],
      ]);

      /** Basic fields */
      $node->setTitle($room['Name']);
      $node->set('field_room_code', $room['Code']);
      $node->set('field_pms_code', $room['PmsCode'] ?? '');
      $node->set('field_category_code', $room['CategoryCode']);
      $node->set('field_active', $room['Active']);
      $node->set('field_display_sort_order', $room['DisplaySortOrder'] ?? 0);

      /** Hotel */
      $node->set('field_hotel_id', $room['Details']['Hotel']['Id']);

      /** Descriptions */
      $node->set('field_short_description', $room['Details']['Description'] ?? '');
      $node->set('field_detailed_description', $room['Details']['DetailedDescription'] ?? '');

      /** Guest limits */
      $guest = $room['Details']['GuestLimit'] ?? [];
      $node->set('field_adults', $guest['Adults'] ?? 0);
      $node->set('field_children', $guest['Children'] ?? 0);
      $node->set('field_max_guests', $guest['GuestLimitTotal'] ?? 0);
      $node->set('field_children_included', $guest['ChildrenIncluded'] ?? FALSE);

      /** Size */
      $size = $room['Details']['Size'] ?? [];
      $node->set('field_size_min', $size['Min'] ?? NULL);
      $node->set('field_size_max', $size['Max'] ?? NULL);
      $node->set('field_size_unit', $size['Units'] ?? 'SquareMeters');

      /** ADA */
      $node->set('field_ada_compliant', $room['Details']['AdaComplaint'] ?? FALSE);

      /** Views (taxonomy) */
      if (!empty($room['Details']['ViewList'])) {
        $viewTids = [];
        foreach ($room['Details']['ViewList'] as $view) {
          $viewTids[] = $this->getOrCreateTerm(
            'room_views',
            $view['Description']
          );
        }
        $node->set('field_room_views', $viewTids);
      }

      /** Features (taxonomy) */
      if (!empty($room['Details']['FeatureList'])) {
        $featureTids = [];
        foreach ($room['Details']['FeatureList'] as $feature) {
          $featureTids[] = $this->getOrCreateTerm(
            'room_features',
            $feature['Description']
          );
        }
        $node->set('field_room_features', $featureTids);
      }

      /** Bedding (Paragraphs) – optional */
      if (!empty($room['Details']['Bedding'])) {
        $paragraphs = [];
        foreach ($room['Details']['Bedding'] as $bed) {
          $paragraph = Paragraph::create([
            'type' => 'room_bedding',
            'field_bed_type' => $bed['Type'] ?? '',
            'field_quantity' => (int) ($bed['Quantity'] ?? 0),
            'field_is_primary' => (bool) ($bed['IsPrimary'] ?? FALSE),
          ]);

          $paragraph->setNewRevision(TRUE);
          $paragraph->save();
          $paragraphs[] = [
            'target_id' => $paragraph->id(),
            'target_revision_id' => $paragraph->getRevisionId(),
          ];
        }
        $node->set('field_bedding', $paragraphs);
      }

      $node->save();
    }
    return TRUE;
  }

  private function getOrCreateTerm(string $vocabulary, string $name): int {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');

    $existing = $storage->loadByProperties([
      'vid' => $vocabulary,
      'name' => $name,
    ]);

    if ($existing) {
      return reset($existing)->id();
    }

    $term = Term::create([
      'vid' => $vocabulary,
      'name' => $name,
    ]);
    $term->save();

    return $term->id();
  }
}

