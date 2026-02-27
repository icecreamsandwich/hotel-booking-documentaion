(function ($, Drupal, once, drupalSettings) {
  "use strict";

  const style = {
    main: { background: '#FFF' },
    base: {
      fontUrl: 'https://fonts.googleapis.com/css2?family=Montserrat:wght@100..900&display=swap',
      fontFamily: 'Montserrat',
      fontSize: '14px',
      backgroundColor: '#ffffff',
      color: '#7D7D7D'
    },
    body: { fontFamily: 'Montserrat', fontSize: '14px', color: '#7D7D7D' },
    input: {
      backgroundColor: '#FAFAFA',
      borderColor: '#e5e5e5',
      borderStyle: 'solid',
      borderWidth: 'thin',
      padding: '10px', 
      fontFamily: 'Montserrat',
      fontSize: '14px',
      color: '#7D7D7D', 
    },
    placeholder: { fontFamily: 'Montserrat', fontSize: '14px', color: '#7D7D7D'
    },
    invalid: { fontFamily: 'Montserrat', fontSize: '14px', color: '#ff0000' }
  };

  Drupal.behaviors.payment = {
    attach(context) {
      $('body').on('click', '.payment-listing input[name=payment-method]', function (e) {
        var checkedValue = $(".payment-listing input[name=payment-method]:checked").val();
        if (checkedValue == 1) {
          $('#hotel-mount-id').show();
        } else {
          $('#hotel-mount-id').hide();
        }
      });

      $('#getOtpBooking').css('display', 'none');
      $('#getOtpBooking').hide();

      const lang = drupalSettings.path.currentLanguage || 'en';
      const paymentPath = '/' + lang + '/booking/payment';

      if (window.location.pathname !== paymentPath) return;
      if (typeof window.NI === 'undefined') {
        console.error('NI SDK not loaded');
        return;
      }

      const state = {
        sessionId: null,
        $btn: null
      };

      const apiKey = drupalSettings.webHostApiKey;
      const outletRef = drupalSettings.apiOutlet;

      // -----------------------------
      // Mount card input (once)
      // -----------------------------
      once('ni-card', '#hotel-mount-id', context).forEach(function () {
        window.NI.mountCardInput('hotel-mount-id', {
          style,
          apiKey,
          outletRef,
          onSuccess,
          onFail,
          onChangeValidStatus() { }
        });
      });

      // -----------------------------
      // Proceed button
      // -----------------------------
      // $('body', context).once('ni-payment').on('click', '#proceed-btn-payment', function (e) {

      once('ni-payment', 'body', context).forEach(function (body) {
        $(body).on('click', '#proceed-btn-payment', function (e) {
          e.preventDefault();
          if(!$('#payment-terms').is(':checked')) {
            toastr.error(Drupal.t('Please accept the terms and conditions to proceed.'));
            $('.theme-loader').hide();
            resetButton();
            return;
          }
          state.$btn = $(this);
          state.$btn
            .addClass('loading')
            .prop('disabled', true)
            .html('<span class="btn-loader"></span> Processing...');

          const checkedValue = $('input[name="payment-method"]:checked').val();
          if (checkedValue == 1) {
            createSession();
          }
          else if(checkedValue == 2) {
            $('.theme-loader').css('display', 'flex');
            InitiatePayment();
        } else {
            $('.theme-loader').css('display', 'flex');
            InitiatePayment();
          }
        });
      });

      // =============================
      // Functions (inside behavior)
      // =============================

      function onSuccess(data) {
        console.log('NI success:', data);
      }

      function onFail(data) {
        console.error('NI fail:', data);
      }

      //Create Session
      function createSession() {
        window.NI.generateSessionId().then(function (response) {
          $('.theme-loader').show();
          state.sessionId = response.session_id;

          const guestCheckout = JSON.parse(localStorage.getItem('guestCheckout'));
          if (!guestCheckout) {
            toastr.error(Drupal.t('Guest details missing'));
            $('.theme-loader').hide();
            resetButton();
            return;
          }

          const roomCart = JSON.parse(localStorage.getItem('roomCart'));
          if(!roomCart) {
            toastr.error(Drupal.t('Room cart details missing'));
            $('.theme-loader').hide();
            resetButton();
            return;
          }
          const requestData = {
            sessionId: state.sessionId,
            firstName: guestCheckout.firstName,
            lastName: guestCheckout.lastName,
            email: guestCheckout.email,
            country: guestCheckout.country,
            totalAmount: roomCart.grand_total,
          };

          $.ajax({
            url: Drupal.url('auth-payment'),
            type: 'POST',
            data: JSON.stringify(requestData),
            contentType: 'application/json',
            dataType: 'json',
            success(paymentResponse) {
              var paymentResponseData;
              try {
                paymentResponseData = JSON.parse(paymentResponse.data);
              } catch (error) {
                toastr.error(Drupal.t("There seems to be an issue with the card details you've entered."));
                return console.error("Error parsing payment response data:", error);
              }
              if(paymentResponseData.paymentMethod && paymentResponseData?.paymentMethod != null){
                const cardCode = getSynxisCardCode(paymentResponseData);
                  if (!cardCode) {
                    toastr.error(
                      Drupal.t('This card type is not supported for hotel reservations. Please use Visa, MasterCard, or Amex.')
                    );
                    return;
                  }
                 var cardDetails = {
                  grand_total: roomCart.grand_total || '',
                  card_code: cardCode || '',
                  card_holder_name: paymentResponseData.paymentMethod.cardholderName || '',
                  card_number: paymentResponseData.paymentMethod.pan || '',
                  expiry_date: paymentResponseData.paymentMethod.expiry || '',
                  cvv: paymentResponseData.paymentMethod.cvv || ''
                }
                //replace * with 0 for card number and cvv because * is not accepted by synxis and 
                // it is only for display purpose in ngenious response, pls remove this as this will be 
                // a security concern. Synxis API should not accept original card numbers (05.02.26)
                cardDetails.card_number = cardDetails.card_number.replace(/\*/g, '0');
                cardDetails.cvv = cardDetails.cvv.replace(/\*/g, '0');
                //format expiry date MMYY
                const [year, month] = cardDetails.expiry_date.split('-');
                cardDetails.expiry_date = month + year.slice(-2);
              }else{
                toastr.error(
                      Drupal.t('Card details are missing in the payment response. Please ensure you have entered valid card information and try again.')
                    );
                return;
              }
             
              $('#getOtpBooking').modal({ backdrop: 'static', keyboard: false });
              $('#getOtpBooking').modal('show');
              window.NI.handlePaymentResponse(paymentResponseData, {
                mountId: 'confirmBookingPopupHotel',
                style: { width: 500, height: 500 }
              }).then(function (niResponse) {
                var orderReference = paymentResponseData.orderReference;
                if (niResponse.status === window.NI.paymentStates.AUTHORISED) {
                  reserveTicket(orderReference, cardDetails);
                  $('#getOtpBooking').modal('hide');
                } else {
                  toastr.error(Drupal.t('Payment not authorised'));
                  $('.theme-loader').hide();
                  resetButton();
                }
              });
            },
            error() {
              toastr.error(Drupal.t('Payment failed'));
              $('.theme-loader').hide();
              resetButton();
            }
          })
        }).catch(function(error) {
            toastr.error(Drupal.t('Kindly input accurate card information'));
            $('.theme-loader').hide();
            resetButton();
            return console.error(error);
        });
      }

    function getSynxisCardCode(niData) {
        if (!niData || !niData.paymentMethod) return '';

        const rawScheme =
        (niData.paymentMethod.scheme ||
          niData.paymentMethod.name ||
          niData.card ||
          '').toLowerCase();

        const scheme = normalizeScheme(rawScheme);

        const cardMap = {
          'visa': 'VI',
          'mastercard': 'MC',
          'master card': 'MC',
          'amex': 'AX',
          'american express': 'AX',
          'american_express': 'AX',
          'diners': 'DN',
          'diners club': 'DN',
          'diners club int\'l': 'DN',
          'discover': 'DS',
          'unionpay': 'UP',
          'china union pay': 'UP',
          'jcb': 'JC',
          'maestro': 'SW',
          'eurocard': 'EC',
          'carte blanche': 'CB',
          'forbrugsforeningskort': 'FB'
        };

        return cardMap[scheme] || '';
      }


      function normalizeScheme(value) {
        return (value || '')
          .toString()
          .trim()
          .toLowerCase()
          .replace(/[_-]+/g, ' ')
          .replace(/\s+/g, ' ');
      }

      //Initiate Payment for apple pay and google pay and tabby
      function InitiatePayment() {
        $('.theme-loader').css('display', 'flex');
          const guestCheckout = JSON.parse(localStorage.getItem('guestCheckout'));
          if (!guestCheckout) {
            toastr.error(Drupal.t('Guest details missing'));
            $('.theme-loader').hide();
            resetButton();
            return;
          }
          const roomCart = JSON.parse(localStorage.getItem('roomCart'));
          if(!roomCart) {
            toastr.error(Drupal.t('Room cart details missing'));
            $('.theme-loader').hide();
            resetButton();
            return;
          }

         const requestData = {
            // sessionId: state.sessionId,
            firstName: guestCheckout.firstName,
            lastName: guestCheckout.lastName,
            email: guestCheckout.email,
            country: guestCheckout.country,
            totalAmount: roomCart.grand_total,
          };

        $.ajax({
          url: Drupal.url("init-payment"),
          type: "POST",
          data: JSON.stringify(requestData),
          contentType: 'application/json',
          dataType: 'json',
          headers: {
            'X-Function-Name': 'InitiatePayment'
          },
          success: function (result) {
            console.log(result);
            var paymentUrl = result.redirectUrl
            toastr.success(result.message);
            if (result.statusCode == 1000) {
              // call the reserveTicket function and redirect
              const roomCart = JSON.parse(localStorage.getItem('roomCart'));
              const guestData = JSON.parse(localStorage.getItem('guestCheckout'));
              
              roomCart.guest = guestData; 
              roomCart.requestData = requestData;
              // for non-card payments
              // roomCart.paymentType = "non-card";
              localStorage.setItem('roomCart', JSON.stringify(roomCart));
              console.log('Reserving ticket for non-card payment...', roomCart);
              fetch(Drupal.url('booking/reserve'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(roomCart)
              })
                .then(res => res.json())
                .then(res => {
                  const referenceId = res.referenceId || '';
                  if (res.status == 'Confirmed' && res.reservationId) {
                    //clear the cart
                    localStorage.removeItem('roomCart');
                    localStorage.removeItem('guestCheckout');
                    // toastr.success(Drupal.t('Booking confirmed. Processing payment...'));
                    // ngenious payment redirect after synxis reservation success
                    setTimeout(() => {
                      window.location.href = paymentUrl;
                    }, 2000);
                  } else {
                    toastr.error(res.message || 'Booking failed. Please try again.');
                    resetButton();
                  }
                })
                .catch((er) => {
                  toastr.error(er.message || 'Booking failed. Please try again.');
                  resetButton();
                });
            } else {
              toastr.error(result.message);
              $('.theme-loader').hide();
            }
          },
        });
    }  

      //Reserve Ticket
      function reserveTicket(orderReference, cardDetails) {
        const roomCart = JSON.parse(localStorage.getItem('roomCart'));
        const guestData = JSON.parse(localStorage.getItem('guestCheckout'));

        roomCart.cardDetails = cardDetails;
        roomCart.guest = guestData;
        roomCart.orderReference = orderReference;

        fetch(Drupal.url('booking/reserve'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(roomCart)
        })
          .then(res => res.json())
          .then(res => {
            const referenceId = res.referenceId || '';
            if (res.status == 'Confirmed' && res.reservationId) {
              toastr.success(Drupal.t('Booking confirmed. Processing payment...'));
              capturePayment(res.reservationId, orderReference, referenceId);
            } else {
              toastr.error(res.message || 'Booking failed. Please try again.');
              setTimeout(() => {
                    window.location.reload();
              }, 2000);
              // throw new Error('Booking not confirmed');
            }
          })
          .catch((er) => {
            toastr.error(er.message || 'Booking failed in the synxis API. Please try again.');
            resetButton();
          });
      }

      //Capture Payment
      function capturePayment(reservationId, orderReference, referenceId) {
        const roomCart = JSON.parse(localStorage.getItem('roomCart'));
        const guestCheckout = JSON.parse(localStorage.getItem('guestCheckout'));
        const requestData = {
          reservationId,
          orderReference,
          referenceId,
          firstName: guestCheckout.firstName,
          lastName: guestCheckout.lastName,
          email: guestCheckout.email,
          country: guestCheckout.country,
          totalAmount: roomCart.grand_total,
        };

        $.ajax({
          url: Drupal.url('capture-payment'),
          type: 'POST',
          data: JSON.stringify(requestData),
          contentType: 'application/json',
          dataType: 'json',
          success(response) {
            toastr.success(Drupal.t('Payment successful.. redirecting to confirmation page'));
            //clear the cart
            localStorage.removeItem('roomCart');
            localStorage.removeItem('guestCheckout');
            //redirect to confirmation page after 2 seconds
            setTimeout(() => {
              window.location.href = Drupal.url('booking/confirmation?ref=' + referenceId);
            }, 2000);
            try {
            } catch (error) {
              toastr.error(Drupal.t('Invalid payment response'));
            }
          },
          error() {
            toastr.error(Drupal.t('Payment capture failed'));
            resetButton();
          }
        });
      }

      function resetButton() {
        if (state.$btn) {
          state.$btn
            .removeClass('loading')
            .prop('disabled', false)
            .html('Pay Now');
        }
      }
    }
  };

})(jQuery, Drupal, once, drupalSettings);
