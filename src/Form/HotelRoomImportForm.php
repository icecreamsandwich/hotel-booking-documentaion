<?php

namespace Drupal\dpr_hotel_booking\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\MessageCommand;
use Drupal\Core\Ajax\InvokeCommand;


class HotelRoomImportForm extends ConfigFormBase
{

  protected function getEditableConfigNames()
  {
    return ['dpr_hotel_booking.settings'];
  }

  public function getFormId()
  {
    return 'dpr_hotel_booking_import_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state)
  {
    $config = $this->config('dpr_hotel_booking.settings');

    $form['api_end_point_sync_rooms'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Room API End Point'),
      '#default_value' => $config->get('api_end_point_sync_rooms'),
      '#required' => TRUE,
      '#description' => $this->t('Example: /api/hotel/rooms'),
    ];

    $form['info'] = [
      '#markup' => '<p>Click below to import hotel rooms from SynXis.</p>',
    ];

    // $form['sync_rooms'] = [
    //   '#type' => 'button',
    //   '#value' => $this->t('Sync Hotel Rooms'),
    //   '#ajax' => [
    //     'callback' => '::syncHotelRooms',
    //     'event' => 'click',
    //     'progress' => [
    //       'type' => 'throbber',
    //       'message' => $this->t('Syncing Hotel Rooms...'),
    //     ],
    //   ],
    //   '#description' => 'Click on this button to generate auth token.',
    // ];

    // Save configuration only
    $form['actions']['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save configuration'),
      '#submit' => ['::submitForm'],
      '#button_type' => 'primary',
    ];

    // Save + Sync prices (batch)
    $form['actions']['sync'] = [
      '#type' => 'button',
      '#value' => $this->t('Sync Hotel Rooms'),
      '#ajax' => [
        'callback' => '::syncHotelRooms',
        'event' => 'click',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Syncing Hotel Rooms...'),
        ],
      ],
      '#description' => 'Click on this button to generate auth token.',
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $this->config('dpr_hotel_booking.settings')
      ->set('api_end_point_sync_rooms', $form_state->getValue('api_end_point_sync_rooms'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  public function syncHotelRooms(array &$form, FormStateInterface $form_state)
  {
    $response = new AjaxResponse();
    try {
      $syncRoomResponse = \Drupal::service('dpr_hotel_booking.importer')->syncRooms();
      if ($syncRoomResponse) {
        $response->addCommand(
          new MessageCommand(
            $this->t('Hotel Rooms synced successfully.'),
            NULL,
            ['type' => 'status']
          )
        );
      } else {
        $response->addCommand(
          new MessageCommand(
            $this->t('Hotel Rooms sync failed (status not 200).'),
            NULL,
            ['type' => 'error']
          )
        );
      }
    } catch (\Throwable $e) {
      \Drupal::logger('dpr_hotel_booking')
        ->error('Hotel Rooms sync error: @msg', ['@msg' => $e->getMessage()]);
      $response->addCommand(
        new MessageCommand(
          $this->t('Failed to sync hotel rooms. Check logs.'),
          NULL,
          ['type' => 'error']
        )
      );
    }

    return $response;
  }
}
