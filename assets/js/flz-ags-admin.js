(function ($) {
  'use strict';

  let pageSearchTimers = {};
  let pageSettings = window.FlzagsAdmin || { ajaxUrl: '', nonce: '', strings: {} };
  let strings = pageSettings.strings || {};

  function pageString(key, fallback) {
    return strings[key] || fallback;
  }

  function normalizeListValue(value) {
    value = String(value || '').toLocaleLowerCase('de');
    return typeof value.normalize === 'function'
      ? value.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      : value;
  }

  function listIncludes(list, value) {
    return String(list || '').split(',').map(function (item) {
      return item.trim();
    }).filter(Boolean).indexOf(String(value)) !== -1;
  }

  function applyAdminCourseList(scope) {
    let searchInput = scope.querySelector('[data-flz-ags-admin-search]');
    let categorySelect = scope.querySelector('[data-flz-ags-admin-category]');
    let gradeSelect = scope.querySelector('[data-flz-ags-admin-grade]');
    let leaderSelect = scope.querySelector('[data-flz-ags-admin-leader]');
    let weekdaySelect = scope.querySelector('[data-flz-ags-admin-weekday]');
    let container = scope.querySelector('[data-flz-ags-admin-items]');
    let status = scope.querySelector('[data-flz-ags-admin-results-status]');
    let noResults = scope.querySelector('[data-flz-ags-admin-no-results]');
    let searchTerm = searchInput ? normalizeListValue(searchInput.value.trim()) : '';
    let category = categorySelect ? normalizeListValue(categorySelect.value) : '';
    let grade = gradeSelect ? gradeSelect.value : '';
    let leader = leaderSelect ? normalizeListValue(leaderSelect.value) : '';
    let weekday = weekdaySelect ? weekdaySelect.value : '';
    let sortKey = scope.FlzagsSortKey || 'default';
    let sortDirection = scope.FlzagsSortDirection === 'descending' ? -1 : 1;
    let allowedSorts = ['default', 'title', 'category', 'grade', 'leader', 'weekday'];
    let items = Array.prototype.slice.call(scope.querySelectorAll('[data-flz-ags-admin-item]'));
    let visibleCount = 0;

    if (allowedSorts.indexOf(sortKey) === -1) sortKey = 'default';

    items.sort(function (left, right) {
      let attribute = 'data-sort-' + sortKey;
      let leftValue = left.getAttribute(attribute) || '';
      let rightValue = right.getAttribute(attribute) || '';
      let numeric = sortKey === 'default' || sortKey === 'grade' || sortKey === 'weekday';
      let comparison = numeric
        ? Number(leftValue) - Number(rightValue)
        : normalizeListValue(leftValue).localeCompare(normalizeListValue(rightValue), 'de');

      if (comparison === 0 && sortKey !== 'title') {
        comparison = normalizeListValue(left.getAttribute('data-sort-title')).localeCompare(normalizeListValue(right.getAttribute('data-sort-title')), 'de');
      }
      return comparison * sortDirection;
    });

    scope.querySelectorAll('[data-flz-ags-admin-sort-button]').forEach(function (button) {
      let header = button.closest('th');
      let active = button.getAttribute('data-flz-ags-admin-sort-button') === sortKey;

      button.setAttribute('aria-pressed', active ? 'true' : 'false');
      if (header) header.setAttribute('aria-sort', active ? (sortDirection === 1 ? 'ascending' : 'descending') : 'none');
    });

    items.forEach(function (item) {
      let details = scope.querySelector('[data-flz-ui-editable-details-for="' + item.id + '"]');
      let allowedGrades = item.getAttribute('data-allowed-grades') || '';
      let show = true;

      if (category) show = normalizeListValue(item.getAttribute('data-category')) === category;
      if (grade) {
        show = show && (item.getAttribute('data-only-grade-7') === '1'
          ? grade === '7'
          : (!allowedGrades || listIncludes(allowedGrades, grade)));
      }
      if (show && weekday) show = listIncludes(item.getAttribute('data-weekdays'), weekday);
      if (show && leader) show = normalizeListValue(item.getAttribute('data-leader')) === leader;
      if (show && searchTerm) show = normalizeListValue(item.getAttribute('data-search')).indexOf(searchTerm) !== -1;

      item.hidden = !show;
      if (show) visibleCount += 1;

      if (details) {
        if (!show && !details.hidden) {
          details.setAttribute('data-flz-ags-filter-hidden', 'true');
          details.hidden = true;
        } else if (show && details.getAttribute('data-flz-ags-filter-hidden') === 'true') {
          details.removeAttribute('data-flz-ags-filter-hidden');
          details.hidden = false;
        }
      }

      if (container) {
        container.appendChild(item);
        if (details) container.appendChild(details);
      }
    });

    if (noResults) noResults.hidden = visibleCount !== 0 || items.length === 0;
    if (status) status.textContent = visibleCount + (visibleCount === 1 ? ' AG angezeigt.' : ' AGs angezeigt.');
  }

  function initAdminCourseLists() {
    if (!document.querySelectorAll) return;

    document.querySelectorAll('[data-flz-ags-admin-list]').forEach(function (scope) {
      scope.querySelectorAll('[data-flz-ags-admin-search]').forEach(function (control) {
        control.addEventListener('input', function () { applyAdminCourseList(scope); });
      });
      scope.querySelectorAll('[data-flz-ags-admin-category], [data-flz-ags-admin-grade], [data-flz-ags-admin-leader], [data-flz-ags-admin-weekday]').forEach(function (control) {
        control.addEventListener('change', function () { applyAdminCourseList(scope); });
      });
      scope.querySelectorAll('[data-flz-ags-admin-sort-button]').forEach(function (button) {
        button.addEventListener('click', function () {
          let sortKey = button.getAttribute('data-flz-ags-admin-sort-button');
          let allowedSorts = ['title', 'category', 'grade', 'leader', 'weekday'];

          if (allowedSorts.indexOf(sortKey) === -1) return;

          if (scope.FlzagsSortKey === sortKey) {
            scope.FlzagsSortDirection = scope.FlzagsSortDirection === 'ascending' ? 'descending' : 'ascending';
          } else {
            scope.FlzagsSortKey = sortKey;
            scope.FlzagsSortDirection = 'ascending';
          }
          applyAdminCourseList(scope);
        });
      });
      applyAdminCourseList(scope);
    });
  }

  function applyAdminRegistrationList(scope) {
    let container = scope.querySelector('[data-flz-ags-registration-items]');
    let status = scope.querySelector('[data-flz-ags-registration-results-status]');
    let noResults = scope.querySelector('[data-flz-ags-registration-no-results]');
    let filters = Array.prototype.slice.call(scope.querySelectorAll('[data-flz-ags-registration-filter]'));
    let items = Array.prototype.slice.call(scope.querySelectorAll('[data-flz-ags-registration-item]'));
    let allowedSorts = ['default', 'student', 'class', 'course', 'slot', 'email', 'status', 'date'];
    let sortKey = scope.FlzagsRegistrationSortKey || 'default';
    let sortDirection = scope.FlzagsRegistrationSortDirection === 'descending' ? -1 : 1;
    let visibleCount = 0;

    if (allowedSorts.indexOf(sortKey) === -1) sortKey = 'default';

    items.sort(function (left, right) {
      let leftValue = left.getAttribute('data-sort-' + sortKey) || '';
      let rightValue = right.getAttribute('data-sort-' + sortKey) || '';
      let numeric = sortKey === 'default';
      let comparison = numeric
        ? Number(leftValue) - Number(rightValue)
        : normalizeListValue(leftValue).localeCompare(normalizeListValue(rightValue), 'de', {numeric: true});

      if (comparison === 0 && sortKey !== 'student') {
        comparison = normalizeListValue(left.getAttribute('data-sort-student')).localeCompare(normalizeListValue(right.getAttribute('data-sort-student')), 'de');
      }
      return comparison * sortDirection;
    });

    scope.querySelectorAll('[data-flz-ags-registration-sort]').forEach(function (button) {
      let header = button.closest('th');
      let active = button.getAttribute('data-flz-ags-registration-sort') === sortKey;

      button.setAttribute('aria-pressed', active ? 'true' : 'false');
      if (header) header.setAttribute('aria-sort', active ? (sortDirection === 1 ? 'ascending' : 'descending') : 'none');
    });

    items.forEach(function (item) {
      const show = filters.every(function (control) {
        let key = control.getAttribute('data-flz-ags-registration-filter');
        let selected = normalizeListValue(control.value).trim();
        let current = normalizeListValue(item.getAttribute('data-filter-' + key));

        if (!selected) return true;
        return control.getAttribute('data-flz-ags-filter-mode') === 'contains'
          ? current.indexOf(selected) !== -1
          : current === selected;
      });

      item.hidden = !show;
      if (show) visibleCount += 1;
      if (container) container.appendChild(item);
    });

    if (container && noResults) container.appendChild(noResults);
    if (noResults) noResults.hidden = visibleCount !== 0 || items.length === 0;
    if (status) status.textContent = visibleCount + (visibleCount === 1 ? ' Anmeldung angezeigt.' : ' Anmeldungen angezeigt.');
  }

  function initAdminRegistrationLists() {
    if (!document.querySelectorAll) return;

    document.querySelectorAll('[data-flz-ags-registration-list]').forEach(function (scope) {
      scope.querySelectorAll('[data-flz-ags-registration-filter]').forEach(function (control) {
        let eventName = control.getAttribute('data-flz-ags-filter-mode') === 'contains' ? 'input' : 'change';
        control.addEventListener(eventName, function () { applyAdminRegistrationList(scope); });
      });
      scope.querySelectorAll('[data-flz-ags-registration-sort]').forEach(function (button) {
        button.addEventListener('click', function () {
          let sortKey = button.getAttribute('data-flz-ags-registration-sort');
          let allowedSorts = ['student', 'class', 'course', 'slot', 'email', 'status', 'date'];

          if (allowedSorts.indexOf(sortKey) === -1) return;

          if (scope.FlzagsRegistrationSortKey === sortKey) {
            scope.FlzagsRegistrationSortDirection = scope.FlzagsRegistrationSortDirection === 'ascending' ? 'descending' : 'ascending';
          } else {
            scope.FlzagsRegistrationSortKey = sortKey;
            scope.FlzagsRegistrationSortDirection = 'ascending';
          }
          applyAdminRegistrationList(scope);
        });
      });
      applyAdminRegistrationList(scope);
    });
  }

  function resetRegistrationSlotOptions(courseSelect) {
    let row = courseSelect.closest('[data-flz-ui-editable-row]');
    let slotSelect = row && row.querySelector('[data-flz-ags-registration-slot]');
    let rawMap = slotSelect && slotSelect.getAttribute('data-flz-ags-registration-slot-map');
    let slotMap = {};
    let courseId = courseSelect.value;

    if (!slotSelect) return;

    try {
      slotMap = rawMap ? JSON.parse(rawMap) : {};
    } catch (error) {
      slotMap = {};
    }

    while (slotSelect.firstChild) {
      slotSelect.removeChild(slotSelect.firstChild);
    }

    slotSelect.appendChild(new Option('Bitte einen freien Slot auswählen', ''));
    Object.keys(slotMap[courseId] || {}).forEach(function (slotId) {
      slotSelect.appendChild(new Option(slotMap[courseId][slotId], slotId));
    });
    slotSelect.value = '';
    slotSelect.disabled = Object.keys(slotMap[courseId] || {}).length === 0;
  }

  function initAdminRegistrationSlotSelectors() {
    if (!document.querySelectorAll) return;

    document.querySelectorAll('[data-flz-ags-registration-course]').forEach(function (courseSelect) {
      courseSelect.addEventListener('change', function () {
        resetRegistrationSlotOptions(courseSelect);
      });
    });
  }

  function setPageMessage($field, message, isError) {
    let $results = $field.find('[data-flz-ags-page-results]');
    $results.empty().append(
      $('<p>')
        .addClass(isError ? 'flz-ags-page-message flz-ags-page-message-error' : 'flz-ags-page-message')
        .text(message)
    );
  }

  function updateSelectedPage($field, page) {
    let $selected = $field.find('[data-flz-ags-page-selected]');
    $field.find('[data-flz-ags-page-id]').val(page && page.id ? page.id : '');
    $selected.empty();

    if (!page || !page.id) {
      $('<strong>')
        .text($field.attr('data-empty-label') || pageString('noSelection', 'Keine Detailseite ausgewählt.'))
        .appendTo($selected);
      return;
    }

    $('<strong>').text(page.label || page.title || ('Seite #' + page.id)).appendTo($selected);
    if (page.editUrl) {
      $selected.append(' · ').append($('<a>').attr('href', page.editUrl).text('bearbeiten'));
    }
    if (page.url) {
      $selected.append(' · ').append(
        $('<a>')
          .attr('href', page.url)
          .attr('target', '_blank')
          .attr('rel', 'noopener noreferrer')
          .text('ansehen')
      );
    }
  }

  function renderPageResults($field, pages) {
    let $results = $field.find('[data-flz-ags-page-results]');
    $results.empty();

    if (!pages || !pages.length) {
      setPageMessage($field, pageString('noResults', 'Keine passende Seite gefunden.'), false);
      return;
    }

    $.each(pages, function (_, page) {
      const $button = $('<button>')
        .attr('type', 'button')
        .addClass('button flz-ags-page-result')
        .text(page.label || page.title || ('Seite #' + page.id))
        .data('flzAgsPage', page);
      $results.append($button);
    });
  }

  function searchPages($input) {
    let term = $.trim($input.val());
    let $field = $input.closest('[data-flz-ags-page-field]');

    if (term.length < 2) {
      $field.find('[data-flz-ags-page-results]').empty();
      return;
    }

    setPageMessage($field, pageString('searching', 'Suche läuft …'), false);
    $.ajax({
      url: pageSettings.ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: {
        action: 'flz_ags_search_detail_pages',
        nonce: pageSettings.nonce,
        term: term
      }
    }).done(function (response) {
      if (!response || !response.success) {
        setPageMessage($field, pageString('searchError', 'Die Seitensuche konnte nicht geladen werden.'), true);
        return;
      }
      renderPageResults($field, response.data.pages || []);
    }).fail(function () {
      setPageMessage($field, pageString('searchError', 'Die Seitensuche konnte nicht geladen werden.'), true);
    });
  }

  $(document).on('click', '[data-flz-ags-media-button]', function (event) {
    event.preventDefault();

    let $field = $(this).closest('.flz-ags-image-field');
    let $input = $field.find('[data-flz-ags-image-input]');
    let $preview = $field.find('[data-flz-ags-image-preview]');

    const frame = wp.media({
      title: 'Vorschaubild auswählen',
      button: { text: 'Bild verwenden' },
      multiple: false,
      library: { type: 'image' }
    });

    frame.on('select', function () {
      let attachment = frame.state().get('selection').first().toJSON();
      let url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
      $input.val(url).trigger('change');
      $preview.attr('src', url);
    });

    frame.open();
  });

  $(document).on('click', '[data-flz-ags-clear-image]', function (event) {
    event.preventDefault();
    let $field = $(this).closest('.flz-ags-image-field');
    $field.find('[data-flz-ags-image-input]').val('').trigger('change');
  });

  $(document).on('change', '[data-flz-ags-image-input]', function () {
    let value = $(this).val();
    let $preview = $(this).closest('.flz-ags-image-field').find('[data-flz-ags-image-preview]');
    if (value) {
      $preview.attr('src', value);
    }
  });

  $(document).on('input', '[data-flz-ags-page-search]', function () {
    let input = this;
    let timerKey = $(input).attr('id') || 'flz-ags-page-search';

    window.clearTimeout(pageSearchTimers[timerKey]);
    pageSearchTimers[timerKey] = window.setTimeout(function () {
      searchPages($(input));
    }, 250);
  });

  $(document).on('click', '.flz-ags-page-result', function (event) {
    event.preventDefault();
    let $button = $(this);
    let $field = $button.closest('[data-flz-ags-page-field]');
    let page = $button.data('flzAgsPage');

    updateSelectedPage($field, page);
    $field.find('[data-flz-ags-page-search]').val(page && page.title ? page.title : '');
    $field.find('[data-flz-ags-page-results]').empty();
  });

  $(document).on('click', '[data-flz-ags-clear-detail-page]', function (event) {
    event.preventDefault();
    let $field = $(this).closest('[data-flz-ags-page-field]');
    updateSelectedPage($field, null);
    $field.find('[data-flz-ags-page-search]').val('');
    $field.find('[data-flz-ags-page-results]').empty();
  });

  $(document).on('click', '[data-flz-ags-create-detail-page]', function (event) {
    event.preventDefault();
    let $button = $(this);
    let $field = $button.closest('[data-flz-ags-page-field]');
    let titleSelector = $button.attr('data-title-source');
    let title = titleSelector ? $.trim($(titleSelector).val()) : '';

    if (!title) {
      setPageMessage($field, pageString('createNeedsTitle', 'Bitte zuerst einen AG-Titel eintragen.'), true);
      return;
    }

    $button.prop('disabled', true);
    setPageMessage($field, pageString('searching', 'Suche läuft …'), false);
    $.ajax({
      url: pageSettings.ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: {
        action: 'flz_ags_create_detail_page',
        nonce: pageSettings.nonce,
        title: title
      }
    }).done(function (response) {
      if (!response || !response.success || !response.data || !response.data.page) {
        setPageMessage(
          $field,
          response && response.data && response.data.message ? response.data.message : pageString('createError', 'Die Detailseite konnte nicht angelegt werden.'),
          true
        );
        return;
      }
      updateSelectedPage($field, response.data.page);
      $field.find('[data-flz-ags-page-search]').val(response.data.page.title || title);
      $field.find('[data-flz-ags-page-results]').empty();
    }).fail(function (xhr) {
      let message = pageString('createError', 'Die Detailseite konnte nicht angelegt werden.');
      if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
        message = xhr.responseJSON.data.message;
      }
      setPageMessage($field, message, true);
    }).always(function () {
      $button.prop('disabled', false);
    });
  });

  initAdminCourseLists();
  initAdminRegistrationLists();
  initAdminRegistrationSlotSelectors();
}(jQuery));
