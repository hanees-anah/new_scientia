(function () {
  'use strict';

  // 1. Update copyright year automatically
  var yearEls = document.querySelectorAll('.js-current-year');
  var currentYear = String(new Date().getFullYear());
  for (var i = 0; i < yearEls.length; i++) {
    yearEls[i].textContent = currentYear;
  }

  // 2. Navbar scroll styling (matches Navbar.jsx)
  var navbar = document.getElementById('site-navbar');
  function updateNavbarScroll() {
    if (!navbar) return;
    if (window.scrollY > 15) {
      navbar.className = 'fixed top-0 left-0 right-0 z-50 transition-all duration-300 bg-white/90 backdrop-blur-md border-b border-slate-200/80 shadow-sm py-2.5 sm:py-3';
    } else {
      navbar.className = 'fixed top-0 left-0 right-0 z-50 transition-all duration-300 bg-white/70 backdrop-blur-sm border-b border-slate-100 py-3.5 sm:py-4';
    }
  }
  window.addEventListener('scroll', updateNavbarScroll, { passive: true });
  updateNavbarScroll();

  // 3. Mobile Menu Drawer Toggle
  var mobileMenuBtn = document.getElementById('mobile-menu-btn');
  var mobileMenu = document.getElementById('mobile-menu');
  var openIcon = document.getElementById('mobile-menu-icon-open');
  var closeIcon = document.getElementById('mobile-menu-icon-close');

  function setMobileMenuOpen(isOpen) {
    if (!mobileMenu || !mobileMenuBtn) return;
    mobileMenuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (isOpen) {
      mobileMenu.classList.remove('hidden');
      if (openIcon) openIcon.classList.add('hidden');
      if (closeIcon) closeIcon.classList.remove('hidden');
    } else {
      mobileMenu.classList.add('hidden');
      if (openIcon) openIcon.classList.remove('hidden');
      if (closeIcon) closeIcon.classList.add('hidden');
    }
  }

  if (mobileMenuBtn && mobileMenu) {
    mobileMenuBtn.addEventListener('click', function () {
      var isHidden = mobileMenu.classList.contains('hidden');
      setMobileMenuOpen(isHidden);
    });

    var mobileLinks = mobileMenu.querySelectorAll('.mobile-nav-link');
    for (var j = 0; j < mobileLinks.length; j++) {
      mobileLinks[j].addEventListener('click', function () {
        setMobileMenuOpen(false);
      });
    }
  }

  // 4. Form Field Validation Rules & Input Constraints + PHP AJAX Submission
  var BASE_INPUT_CLASS = 'w-full px-3.5 py-2.5 rounded-xl border text-sm transition-all focus:outline-none';
  var ERROR_INPUT_CLASS = BASE_INPUT_CLASS + ' border-rose-300 bg-rose-50/30 text-rose-900 placeholder-rose-300 focus:ring-2 focus:ring-rose-400 focus:border-rose-400';

  function getValidInputClass(formType) {
    if (formType === 'contact') {
      return BASE_INPUT_CLASS + ' border-emerald-300/80 bg-white text-brand-charcoal focus:ring-2 focus:ring-[#00448C]/20 focus:border-[#00448C]';
    }
    return BASE_INPUT_CLASS + ' border-emerald-300/80 bg-white text-brand-charcoal focus:ring-2 focus:ring-[#00448C] focus:border-transparent';
  }

  function getDefaultInputClass(formType) {
    if (formType === 'contact') {
      return BASE_INPUT_CLASS + ' border-slate-200 text-brand-charcoal placeholder-slate-400 focus:ring-2 focus:ring-[#00448C]/20 focus:border-[#00448C] bg-slate-50/50 focus:bg-white';
    }
    return BASE_INPUT_CLASS + ' border-slate-200 text-brand-charcoal placeholder-slate-400 focus:ring-2 focus:ring-[#00448C] focus:border-transparent bg-slate-50/50 focus:bg-white';
  }

  function validatePhoneValue(trimmed, isRequired) {
    if (!trimmed) {
      return isRequired ? 'Phone / WhatsApp number is required' : '';
    }
    if (trimmed.length > 18) {
      return 'Phone number cannot exceed 18 characters';
    }
    var digitsOnly = trimmed.replace(/[^0-9]/g, '');
    if (digitsOnly.length < 10) return 'Phone number must contain at least 10 digits';
    if (digitsOnly.length > 15) return 'Phone number cannot exceed 15 digits';
    if (!/^[+]?(?:[\s\-().\/]*[0-9]){10,15}[\s\-().\/]*$/.test(trimmed)) {
      return 'Please enter a valid phone number format';
    }
    return '';
  }

  function validateField(formType, fieldName, value) {
    var trimmed = (value || '').trim();

    switch (fieldName) {
      case 'name':
        if (!trimmed) return 'Your name is required';
        if (trimmed.length < 2) return 'Name must be at least 2 characters';
        if (trimmed.length > 60) return 'Name cannot exceed 60 characters';
        if (!/^[a-zA-Z\s.'-]+$/.test(trimmed)) return 'Name can only contain letters, spaces, and hyphens';
        if (!/[a-zA-Z].*[a-zA-Z]/.test(trimmed)) return 'Name must contain at least 2 letters';
        return '';

      case 'email':
        if (!trimmed) return 'Work email is required';
        if (trimmed.length > 100) return 'Email cannot exceed 100 characters';
        if (trimmed.indexOf('..') !== -1 || !/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(trimmed)) {
          return 'Please enter a valid work email (e.g. name@company.com)';
        }
        return '';

      case 'phone':
        return validatePhoneValue(trimmed, formType === 'hero');

      case 'interest':
      case 'product':
        if (!trimmed) return 'Please select a valid inquiry topic';
        return '';

      case 'message':
        if (formType === 'hero') {
          if (trimmed && trimmed.length < 10) {
            return 'Please provide at least 10 characters describing your project';
          }
          if (trimmed.length > 500) {
            return 'Project description cannot exceed 500 characters';
          }
        } else {
          if (!trimmed) return 'Please provide details about your project';
          if (trimmed.length < 10) return 'Message must be at least 10 characters long';
          if (trimmed.length > 1000) return 'Message cannot exceed 1000 characters';
        }
        return '';

      default:
        return '';
    }
  }

  function setupInquiryForm(form) {
    var card = form.closest('[data-inquiry-card]');
    if (!card) return;

    var formType = form.getAttribute('data-form-type') || 'hero';
    var successBox = card.querySelector('.js-form-success');
    var successMsgEl = card.querySelector('.js-success-message');
    var resetBtn = card.querySelector('.js-reset-form');
    var serverErrorBox = form.querySelector('.js-form-server-error');
    var submitBtn = form.querySelector('.js-submit-btn');
    var btnLabel = submitBtn ? submitBtn.querySelector('.js-btn-label') : null;
    var btnIcon = submitBtn ? submitBtn.querySelector('.js-btn-icon') : null;
    var defaultBtnText = btnLabel ? btnLabel.textContent : 'Submit Inquiry';
    var loadingBtnText = formType === 'hero' ? 'Validating & Preparing Consultation...' : 'Validating & Sending...';

    var touched = {};
    var topicFieldName = formType === 'hero' ? 'interest' : 'product';
    var fieldNames = ['name', 'email', 'phone', topicFieldName, 'message'];

    function updateCounter(fieldEl) {
      if (!fieldEl || fieldEl.name !== 'message') return;
      var counter = form.querySelector('[data-char-counter="message"]');
      if (!counter) return;
      var max = parseInt(counter.getAttribute('data-max') || '500', 10);
      var warn = parseInt(counter.getAttribute('data-warn') || '450', 10);
      var len = fieldEl.value.length;
      counter.textContent = len + '/' + max;
      if (len > warn) {
        counter.className = 'text-[10px] font-mono text-amber-600 font-bold';
      } else {
        counter.className = 'text-[10px] font-mono text-slate-400';
      }
    }

    function applyFieldState(fieldName, errorMsg) {
      var input = form.querySelector('[name="' + fieldName + '"]');
      var errorBox = form.querySelector('[data-error-for="' + fieldName + '"]');
      var errorText = errorBox ? errorBox.querySelector('.js-error-text') : null;
      var validBadge = form.querySelector('[data-valid-badge="' + fieldName + '"]');
      if (!input) return;

      var isTextarea = input.tagName.toLowerCase() === 'textarea';
      var resizeClass = isTextarea ? (formType === 'hero' ? ' resize-none' : ' resize-y') : '';

      var isTouched = !!touched[fieldName];
      var hasValue = !!input.value.trim();

      if (isTouched && errorMsg) {
        input.className = ERROR_INPUT_CLASS + resizeClass;
        input.setAttribute('aria-invalid', 'true');
        if (errorBox && errorText) {
          errorText.textContent = errorMsg;
          errorBox.classList.remove('hidden');
          errorBox.classList.add('flex');
        }
        if (validBadge) {
          validBadge.classList.add('hidden');
          validBadge.classList.remove('flex');
        }
      } else if (isTouched && !errorMsg && hasValue) {
        input.className = getValidInputClass(formType) + resizeClass;
        input.setAttribute('aria-invalid', 'false');
        if (errorBox) {
          errorBox.classList.add('hidden');
          errorBox.classList.remove('flex');
        }
        if (validBadge) {
          validBadge.classList.remove('hidden');
          validBadge.classList.add('flex');
        }
      } else {
        input.className = getDefaultInputClass(formType) + resizeClass;
        input.setAttribute('aria-invalid', 'false');
        if (errorBox) {
          errorBox.classList.add('hidden');
          errorBox.classList.remove('flex');
        }
        if (validBadge) {
          validBadge.classList.add('hidden');
          validBadge.classList.remove('flex');
        }
      }
    }

    fieldNames.forEach(function (fieldName) {
      var input = form.querySelector('[name="' + fieldName + '"]');
      if (!input) return;

      input.addEventListener('input', function () {
        if (fieldName === 'phone') {
          input.value = input.value.replace(/[^0-9+\s\-()]/g, '').slice(0, 18);
        } else if (fieldName === 'name') {
          input.value = input.value.slice(0, 60);
        } else if (fieldName === 'email') {
          input.value = input.value.slice(0, 100);
        } else if (fieldName === 'message') {
          var maxLen = formType === 'hero' ? 500 : 1000;
          input.value = input.value.slice(0, maxLen);
          updateCounter(input);
        }

        if (touched[fieldName]) {
          applyFieldState(fieldName, validateField(formType, fieldName, input.value));
        }
      });

      input.addEventListener('blur', function () {
        touched[fieldName] = true;
        applyFieldState(fieldName, validateField(formType, fieldName, input.value));
      });
    });

    var initialMsgInput = form.querySelector('[name="message"]');
    if (initialMsgInput) updateCounter(initialMsgInput);

    function setLoading(isLoading) {
      if (!submitBtn) return;
      submitBtn.disabled = isLoading;
      if (btnLabel) {
        btnLabel.textContent = isLoading ? loadingBtnText : defaultBtnText;
      }
      if (btnIcon) {
        if (isLoading) btnIcon.classList.add('hidden');
        else btnIcon.classList.remove('hidden');
      }
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();

      if (serverErrorBox) {
        serverErrorBox.classList.add('hidden');
        serverErrorBox.textContent = '';
      }

      var firstInvalidInput = null;
      fieldNames.forEach(function (fieldName) {
        touched[fieldName] = true;
        var input = form.querySelector('[name="' + fieldName + '"]');
        if (!input) return;
        var err = validateField(formType, fieldName, input.value);
        applyFieldState(fieldName, err);
        if (err && !firstInvalidInput) {
          firstInvalidInput = input;
        }
      });

      if (firstInvalidInput) {
        firstInvalidInput.focus();
        return;
      }

      setLoading(true);

      var formData = new FormData(form);

      fetch(form.getAttribute('action') || 'submit-inquiry.php', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      })
        .then(function (response) {
          return response.json().then(function (data) {
            return { ok: response.ok, status: response.status, data: data };
          });
        })
        .then(function (result) {
          setLoading(false);

          if (result.ok && result.data && result.data.success) {
            form.classList.add('hidden');
            if (successMsgEl && result.data.message) {
              successMsgEl.textContent = result.data.message;
            }
            if (successBox) {
              successBox.classList.remove('hidden');
            }
            return;
          }

          if (result.data && result.data.errors) {
            var serverFirst = null;
            var fallbackMessages = [];
            Object.keys(result.data.errors).forEach(function (field) {
              var errorBox = form.querySelector('[data-error-for="' + field + '"]');
              if (errorBox) {
                touched[field] = true;
                applyFieldState(field, result.data.errors[field]);
                if (!serverFirst) {
                  serverFirst = form.querySelector('[name="' + field + '"]');
                }
              } else {
                fallbackMessages.push(result.data.errors[field]);
              }
            });
            if (fallbackMessages.length && serverErrorBox) {
              serverErrorBox.textContent = fallbackMessages.join(' ');
              serverErrorBox.classList.remove('hidden');
            }
            if (serverFirst) serverFirst.focus();
          } else if (serverErrorBox) {
            serverErrorBox.textContent = (result.data && result.data.message) || 'Unable to submit inquiry right now. Please try again.';
            serverErrorBox.classList.remove('hidden');
          }
        })
        .catch(function () {
          setLoading(false);
          if (serverErrorBox) {
            serverErrorBox.textContent = 'Connection error while submitting form. Please ensure PHP server is running or contact support@scientiaindia.com.';
            serverErrorBox.classList.remove('hidden');
          }
        });
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        form.reset();
        touched = {};
        fieldNames.forEach(function (fieldName) {
          applyFieldState(fieldName, '');
        });
        var msgInput = form.querySelector('[name="message"]');
        if (msgInput) updateCounter(msgInput);
        if (serverErrorBox) {
          serverErrorBox.classList.add('hidden');
          serverErrorBox.textContent = '';
        }
        if (successBox) successBox.classList.add('hidden');
        form.classList.remove('hidden');
      });
    }
  }

  var forms = document.querySelectorAll('.js-php-form');
  for (var f = 0; f < forms.length; f++) {
    setupInquiryForm(forms[f]);
  }
})();
