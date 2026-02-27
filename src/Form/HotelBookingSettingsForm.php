<?php

namespace Drupal\dpr_hotel_booking\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\MessageCommand;
use Drupal\Core\Ajax\InvokeCommand;


class HotelBookingSettingsForm extends ConfigFormBase
{

  protected function getEditableConfigNames()
  {
    return ['dpr_hotel_booking.settings'];
  }

  public function getFormId()
  {
    return 'dpr_hotel_booking_settings_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state)
  {
    $config = $this->config('dpr_hotel_booking.settings');

    $form['api'] = [
      '#type' => 'details',
      '#title' => 'SynXis API Settings',
      '#open' => TRUE,
    ];

    $form['api']['base_url'] = [
      '#type' => 'textfield',
      '#title' => 'Base URL',
      '#default_value' => $config->get('base_url'),
      '#required' => TRUE,
    ];

    $form['api']['auth_basic_header'] = [
      '#type' => 'textfield',
      '#title' => 'Authorization Header (Basic)',
      '#default_value' => $config->get('auth_basic_header'),
      '#required' => TRUE,
    ];

    $form['api']['chain_id'] = [
      '#type' => 'number',
      '#title' => 'Chain ID',
      '#default_value' => $config->get('chain_id'),
    ];

    $form['api']['hotel_id'] = [
      '#type' => 'number',
      '#title' => 'Hotel ID',
      '#default_value' => $config->get('hotel_id'),
    ];

    $form['api']['view'] = [
      '#type' => 'textfield',
      '#title' => 'View',
      '#default_value' => $config->get('view'),
    ];

    $form['api']['generated_token'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Generated Token'),
      '#description' => $this->t('Generated Token'),
      '#default_value' => $config->get('generated_token'),
    ];

    $form['api']['generate'] = [
      '#type' => 'button',
      '#value' => $this->t('Generate auth token'),
      '#ajax' => [
        'callback' => '::generateAuthToken',
        'event' => 'click',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Generate Auth Token...'),
        ],
      ],
      '#description' => 'Click on this button to generate auth token.',

    ];

    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $this->config('dpr_hotel_booking.settings')
      ->set('base_url', $form_state->getValue('base_url'))
      ->set('chain_id', $form_state->getValue('chain_id'))
      ->set('hotel_id', $form_state->getValue('hotel_id'))
      ->set('auth_basic_header', $form_state->getValue('auth_basic_header'))
      ->set('view', $form_state->getValue('view'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  public function generateAuthToken(array &$form, FormStateInterface $form_state)
  {
    $response = new AjaxResponse();
    try {
      $authToken = \Drupal::service('dpr_hotel_booking.auth')->getToken();

      if ($authToken) {
        $this->config('dpr_hotel_booking.settings')
          ->set('generated_token', $authToken)
          ->save();

        $response->addCommand(
          new MessageCommand(
            $this->t('Auth token successfully generated.'),
            NULL,
            ['type' => 'status']
          )
        );

        $response->addCommand(new InvokeCommand(
          'textarea[name="generated_token"]',
          'val',
          [$authToken]
        ));
        
      } else {
        $response->addCommand(
          new MessageCommand(
            $this->t('Auth token generation failed (status not 200).'),
            NULL,
            ['type' => 'error']
          )
        );
      }
    } catch (\Throwable $e) {
      \Drupal::logger('dpr_hotel_booking')
        ->error('Auth token error: @msg', ['@msg' => $e->getMessage()]);
      $response->addCommand(
        new MessageCommand(
          $this->t('Failed to generate auth token. Check logs.'),
          NULL,
          ['type' => 'error']
        )
      );
    }

    return $response;
  }
}
