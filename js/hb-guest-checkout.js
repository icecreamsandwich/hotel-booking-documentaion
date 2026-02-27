(function ($, Drupal) {

  // AMAZING GUEST CHECKOUT FORM SUBMIT
  $('body').on('click', '.continue-guest', function(e) {
    e.preventDefault();
  
    $('.theme-loader').css('display', 'flex');
    $('.errorCheckout').remove();
  
    var firstName = $('#firstName').val();
    var lastName = $('#lastName').val();
    var email = $('#checkoutEmail').val();
    var phone_code = $('#country_code').val();
    var phone_number = $('#checkoutPhone').val();
    var country = $('#country_of_residence').val();
    var receive_updates = $('#receive-updates').prop('checked') ? 1 : 0;
  
    var validationStatus = false;
    var data = {
      firstName,
      lastName,
      email,
      phone_code,
      phone_number,
      country,
      receive_updates
    };
    localStorage.setItem('guestCheckout', JSON.stringify(data));
  
    if(firstName === '') { $('#firstName').parent().append('<span class="error errorCheckout">'+ Drupal.t('First Name is required.') +'</span>'); validationStatus = true; }
    if(lastName === '') { $('#lastName').parent().append('<span class="error errorCheckout">'+ Drupal.t('Last Name is required.') +'</span>'); validationStatus = true; }
    if(email === '' || !isEmail(email)) { $('#checkoutEmail').parent().append('<span class="error errorCheckout">'+ Drupal.t('Email Address is required.') +'</span>'); validationStatus = true; }
    if(country === '') { $('#checkoutCountry').parent().append('<span class="error errorCheckout">'+ Drupal.t('Please choose valid country') +'</span>'); validationStatus = true; }
    if(phone_code === '') { $('#country_code').parent().append('<span class="error errorCheckout">'+ Drupal.t('Please select a country phone code') +'</span>'); validationStatus = true; }
    if(phone_number === '') { $('.checkout-phonenumber').parent().append('<span class="error errorCheckout">'+ Drupal.t('Please enter phone number') +'</span>'); validationStatus = true; }
  
    if(validationStatus) { 
      $('.theme-loader').hide(); 
      return false; 
    }
    amazingGuestCheckout(firstName, lastName, email, phone_code, phone_number, country, receive_updates);
  });


  // EMAIL VALIDATION
  function isEmail(email) {
    var regex = /^([a-zA-Z0-9_.+-])+\@(([a-zA-Z0-9-])+\.)+([a-zA-Z0-9]{2,4})+$/;
    return regex.test(email);
  }

  // AMAZING GUEST CHECKOUT AJAX FUNCTION
  function amazingGuestCheckout(firstName, lastName, email, phone_code, phone_number, country, receive_updates) {
    $('.theme-loader').css('display', 'flex');
    var requestdata = {
      firstName,
      lastName,
      email,
      phone_code,
      phone_number,
      country,
      receive_updates
    };
    console.log('AJAX request data:', requestdata);
    fetch(Drupal.url('guest-checkout-crm'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(requestdata)
    })
      .then((res) => res.json())
      .then((data) => {
        console.log('AJAX response data:', data);
        if (data.statusCode == 1000) {
          $('.theme-loader').hide();
          window.location.href = Drupal.url('booking/payment');
        }
      })
      .catch(() => {
        toastr.error(Drupal.t('Whoops, something went wrong. Please contact your administrator!'));
        $('.theme-loader').hide();
      });
  }

  //Clicking on the guest checkout proceed button , navigate to payment page  
  // $('#proceed-btn-guest').on('click', function (e) {
  //   e.preventDefault();
  //   const data = {
  //     first_name: $('[name="first_name"]').val(),
  //     last_name: $('[name="last_name"]').val(),
  //     email: $('[name="email"]').val(),
  //     phone: $('[name="phone"]').val(),
  //     country_code: $('[name="country_code"]').val(),
  //     country: $('[name="country"]').val(),
  //   };
  //   localStorage.setItem('guestCheckout', JSON.stringify(data));
  //   window.location.href = Drupal.url('booking/payment');
  // });

  //Clicking on the booking summary proceed button , navigate to guest checkout page
    $('#proceed-btn-summary').on('click', function () {
      window.location.href = Drupal.url('booking/guest-checkout');
    });

})(jQuery, Drupal);
