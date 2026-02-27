<?php

namespace Drupal\dpr_hotel_booking\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

class SyncPricesForm extends ConfigFormBase {

  protected function getEditableConfigNames() {
    return ['dpr_hotel_booking.settings'];
  }

  public function getFormId() {
    return 'dpr_hotel_booking_sync_prices_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('dpr_hotel_booking.settings');

    $form['api_end_point_sync_prices'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Rates API End Point'),
      '#default_value' => $config->get('api_end_point_sync_prices'),
      '#required' => TRUE,
      '#description' => $this->t('Example: /api/hotel/rates'),
    ];

    $form['chain_id'] = [
      '#type' => 'number',
      '#title' => $this->t('Chain ID'),
      '#default_value' => $config->get('chain_id'),
    ];

    $form['hotel_id'] = [
      '#type' => 'number',
      '#title' => $this->t('Hotel ID'),
      '#default_value' => $config->get('hotel_id'),
    ];

    /* ---------- ACTION BUTTONS ---------- */
    $form['actions'] = [
      '#type' => 'actions',
    ];

    // Save configuration only
    $form['actions']['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save configuration'),
      '#submit' => ['::saveConfiguration'],
      '#button_type' => 'primary',
    ];

    // Save + Sync prices (batch)
    $form['actions']['sync'] = [
      '#type' => 'submit',
      '#value' => $this->t('Sync prices'),
      '#submit' => ['::syncPrices'],
    ];

    return $form;
  }

  /**
   * Save configuration only.
   */
  public function saveConfiguration(array &$form, FormStateInterface $form_state) {
    $this->saveConfigValues($form_state);
    $this->messenger()->addStatus($this->t('Configuration saved successfully.'));
  }

  /**
   * Save configuration + trigger batch sync.
   */
  public function syncPrices(array &$form, FormStateInterface $form_state) {
    $this->saveConfigValues($form_state);

    // Trigger batch
    dpr_hotel_booking_start_price_sync();

    $this->messenger()->addStatus($this->t('Price sync started.'));
  }

  /**
   * Shared config save logic.
   */
  protected function saveConfigValues(FormStateInterface $form_state) {
    $this->config('dpr_hotel_booking.settings')
      ->set('api_end_point_sync_prices', $form_state->getValue('api_end_point_sync_prices'))
      ->set('chain_id', $form_state->getValue('chain_id'))
      ->set('hotel_id', $form_state->getValue('hotel_id'))
      ->save();
  }

}
