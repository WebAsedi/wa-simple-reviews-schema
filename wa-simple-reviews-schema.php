<?php

/**
 * Plugin Name: Simple Reviews Schema
 * Description: Simple metabox to manage Review schema (JSON-LD) per post/page. Lightweight, no dependencies.
 * Version: 1.0.4
 * Author: WebAsedi
 * Author URI: https://webasedi.com
 */

if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/vendor/autoload.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$srsUpdateChecker = PucFactory::buildUpdateChecker(
    'https://github.com/WebAsedi/wa-simple-reviews-schema/',
    __FILE__,
    'wa-simple-reviews-schema'
);
$srsUpdateChecker->setBranch('master');
$srsUpdateChecker->getVcsApi()->enableReleaseAssets();

class SRS_Simple_Reviews_Schema
{
    const META_KEY = '_srs_reviews';
    const NONCE_KEY = 'srs_reviews_nonce';

    public static function init(): void
    {
        add_action('add_meta_boxes', [__CLASS__, 'add_metabox']);
        add_action('save_post', [__CLASS__, 'save_metabox']);
        add_action('wp_head', [__CLASS__, 'output_jsonld'], 5);

        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_assets']);

        // Admin list table integration (columns + AJAX)
        add_action('admin_init', [__CLASS__, 'register_admin_columns']);
        add_action('wp_ajax_srs_get_reviews', [__CLASS__, 'ajax_get_reviews']);
        add_action('wp_ajax_srs_save_reviews', [__CLASS__, 'ajax_save_reviews']);
    }

    public static function add_metabox(): void
    {
        $screens = ['post', 'page'];
        foreach ($screens as $screen) {
            add_meta_box(
                'srs_reviews_schema',
                __('Reviews schema', 'srs'),
                [__CLASS__, 'render_metabox'],
                $screen,
                'side',
                'default'
            );
        }
    }

    public static function admin_assets(string $hook): void {
        // Single post/page edit screen (metabox UI)
        if (in_array($hook, ['post.php', 'post-new.php'], true)) {
            $js = <<<'JS'
(function () {
  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function escText(v) {
    return v == null ? '' : String(v);
  }

  function templateItem(index) {
    return (
      '<div class="srs-item" data-index="' + index + '">' +
        '<input type="hidden" name="srs_reviews[' + index + '][author]" />' +
        '<input type="hidden" name="srs_reviews[' + index + '][rating]" />' +
        '<input type="hidden" name="srs_reviews[' + index + '][date]" />' +
        '<textarea name="srs_reviews[' + index + '][body]" style="display:none;"></textarea>' +
        '<input type="hidden" name="srs_reviews[' + index + '][item_name]" />' +
        '<input type="hidden" name="srs_reviews[' + index + '][item_url]" />' +
      '</div>'
    );
  }

  function renumber(container) {
    var items = qsa('.srs-item', container);
    items.forEach(function (item, idx) {
      item.setAttribute('data-index', idx);
      qsa('[name]', item).forEach(function (el) {
        var name = el.getAttribute('name');
        if (!name) return;
        el.setAttribute('name', name.replace(/srs_reviews\[\d+\]/, 'srs_reviews[' + idx + ']'));
      });
    });
  }

  function getItemData(item) {
    return {
      author: qs('input[name^="srs_reviews"][name$="[author]"]', item).value || '',
      rating: qs('input[name^="srs_reviews"][name$="[rating]"]', item).value || '',
      date: qs('input[name^="srs_reviews"][name$="[date]"]', item).value || '',
      body: qs('textarea[name^="srs_reviews"][name$="[body]"]', item).value || '',
      item_name: qs('input[name^="srs_reviews"][name$="[item_name]"]', item).value || '',
      item_url: qs('input[name^="srs_reviews"][name$="[item_url]"]', item).value || ''
    };
  }

  function setItemData(item, data) {
    qs('input[name^="srs_reviews"][name$="[author]"]', item).value = data.author || '';
    qs('input[name^="srs_reviews"][name$="[rating]"]', item).value = data.rating || '';
    qs('input[name^="srs_reviews"][name$="[date]"]', item).value = data.date || '';
    qs('textarea[name^="srs_reviews"][name$="[body]"]', item).value = data.body || '';
    qs('input[name^="srs_reviews"][name$="[item_name]"]', item).value = data.item_name || '';
    qs('input[name^="srs_reviews"][name$="[item_url]"]', item).value = data.item_url || '';
  }

  function renderTable(box) {
    var list = qs('.srs-list', box);
    var tbody = qs('.srs-table-body', box);
    if (!list || !tbody) return;

    tbody.innerHTML = '';
    var items = qsa('.srs-item', list);

    items.forEach(function (item, idx) {
      var data = getItemData(item);
      var tr = document.createElement('tr');
      tr.dataset.index = String(idx);
      tr.innerHTML =
        '<td>' + escText(data.author) + '</td>' +
        '<td>' + escText(data.rating) + '</td>' +
        '<td>' + escText(data.date) + '</td>' +
        '<td>' +
          '<button type="button" class="button button-small srs-edit">Edit</button> ' +
          '<button type="button" class="button button-link-delete srs-remove">Remove</button>' +
        '</td>';
      tbody.appendChild(tr);
    });
  }

  function openModal(box, index) {
    var modal = qs('.srs-modal', box);
    if (!modal) return;

    var list = qs('.srs-list', box);
    var items = qsa('.srs-item', list);

    var fieldIndex = qs('.srs-modal-index', modal);
    var fAuthor = qs('.srs-field-author', modal);
    var fRating = qs('.srs-field-rating', modal);
    var fDate = qs('.srs-field-date', modal);
    var fBody = qs('.srs-field-body', modal);
    var fItemName = qs('.srs-field-item-name', modal);
    var fItemUrl = qs('.srs-field-item-url', modal);

    if (index != null && index >= 0 && index < items.length) {
      var data = getItemData(items[index]);
      fieldIndex.value = String(index);
      fAuthor.value = data.author;
      fRating.value = data.rating;
      fDate.value = data.date;
      fBody.value = data.body;
      fItemName.value = data.item_name;
      fItemUrl.value = data.item_url;
    } else {
      fieldIndex.value = '';
      fAuthor.value = '';
      fRating.value = '';
      fDate.value = '';
      fBody.value = '';
      fItemName.value = '';
      fItemUrl.value = '';
    }

    modal.setAttribute('aria-hidden', 'false');
    modal.classList.add('srs-modal-open');
  }

  function closeModal(box) {
    var modal = qs('.srs-modal', box);
    if (!modal) return;
    modal.setAttribute('aria-hidden', 'true');
    modal.classList.remove('srs-modal-open');
  }

  function collectListData(list) {
    var items = qsa('.srs-item', list);
    var arr = [];
    items.forEach(function (item) { arr.push(getItemData(item)); });
    return arr;
  }

  function loadListData(list, reviews) {
    list.innerHTML = '';
    (reviews || []).forEach(function (r, i) {
      var wrapper = document.createElement('div');
      wrapper.innerHTML = templateItem(i);
      var item = wrapper.firstElementChild;
      list.appendChild(item);
      setItemData(item, r);
    });
    renumber(list);
  }

  function syncLangInput(box, lang) {
    var input = qs('.srs-lang-json[data-lang="' + lang + '"]', box);
    if (!input) return;
    var list = qs('.srs-list', box);
    input.value = JSON.stringify(collectListData(list));
  }

  function switchLang(box, newLang) {
    var activeLangInput = qs('.srs-active-lang', box);
    if (!activeLangInput) return;
    var oldLang = activeLangInput.value;

    syncLangInput(box, oldLang);

    var newInput = qs('.srs-lang-json[data-lang="' + newLang + '"]', box);
    var reviews = [];
    if (newInput) {
      try { reviews = JSON.parse(newInput.value); } catch(e) { reviews = []; }
    }
    var list = qs('.srs-list', box);
    loadListData(list, reviews);
    renderTable(box);
    activeLangInput.value = newLang;

    qsa('.srs-lang-tab', box).forEach(function (tab) {
      tab.classList.toggle('srs-lang-active', tab.getAttribute('data-lang') === newLang);
    });
  }

  function onReady() {
    var box = qs('#srs-reviews-box');
    if (!box) return;

    var list = qs('.srs-list', box);
    var addBtn = qs('.srs-add', box);
    var tableBody = qs('.srs-table-body', box);
    var modal = qs('.srs-modal', box);

    if (!list || !addBtn || !tableBody || !modal) return;

    // Initial renumber + table build (in case PHP rendered existing items)
    renumber(list);
    renderTable(box);

    // Language tabs
    qsa('.srs-lang-tab', box).forEach(function (tab) {
      tab.addEventListener('click', function () {
        var lang = tab.getAttribute('data-lang');
        if (lang) switchLang(box, lang);
      });
    });

    // Before form submit: sync current language data to hidden input
    var form = box.closest('form');
    if (form && qs('.srs-active-lang', box)) {
      form.addEventListener('submit', function () {
        var activeLang = qs('.srs-active-lang', box).value;
        syncLangInput(box, activeLang);
      });
    }

    addBtn.addEventListener('click', function () {
      openModal(box, null);
    });

    tableBody.addEventListener('click', function (e) {
      var editBtn = e.target.closest('.srs-edit');
      var removeBtn = e.target.closest('.srs-remove');
      var row = e.target.closest('tr');
      if (!row) return;
      var index = parseInt(row.dataset.index || '-1', 10);
      if (isNaN(index) || index < 0) return;

      if (editBtn) {
        openModal(box, index);
        return;
      }

      if (removeBtn) {
        var items = qsa('.srs-item', list);
        if (index < items.length) {
          items[index].remove();
          renumber(list);
          renderTable(box);
        }
      }
    });

    var closeBtn = qs('.srs-modal-cancel', modal);
    var saveBtn = qs('.srs-modal-save', modal);

    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        closeModal(box);
      });
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        var fieldIndex = qs('.srs-modal-index', modal);
        var idxStr = fieldIndex.value;
        var index = idxStr === '' ? -1 : parseInt(idxStr, 10);

        var data = {
          author: qs('.srs-field-author', modal).value.trim(),
          rating: qs('.srs-field-rating', modal).value.trim(),
          date: qs('.srs-field-date', modal).value.trim(),
          body: qs('.srs-field-body', modal).value.trim(),
          item_name: qs('.srs-field-item-name', modal).value.trim(),
          item_url: qs('.srs-field-item-url', modal).value.trim()
        };

        if (!data.author || !data.body || !data.rating) {
          alert('Author, Rating and Review body are required.');
          return;
        }

        var items = qsa('.srs-item', list);
        var item;

        if (index >= 0 && index < items.length) {
          item = items[index];
        } else {
          var wrapper = document.createElement('div');
          wrapper.innerHTML = templateItem(items.length);
          item = wrapper.firstElementChild;
          list.appendChild(item);
        }

        setItemData(item, data);
        renumber(list);
        renderTable(box);
        closeModal(box);
      });
    }

  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onReady);
  } else {
    onReady();
  }
})();
JS;

            $css = <<<'CSS'
#srs-reviews-box { font-size: 13px; }
#srs-reviews-box .srs-lang-tabs { display: flex; gap: 0; margin-bottom: 10px; border-bottom: 1px solid #ddd; }
#srs-reviews-box .srs-lang-tab { padding: 6px 12px; border: 1px solid transparent; border-bottom: none; background: none; cursor: pointer; margin-bottom: -1px; border-radius: 3px 3px 0 0; font-size: 12px; color: #555; }
#srs-reviews-box .srs-lang-tab:hover { background: #f0f0f0; }
#srs-reviews-box .srs-lang-tab.srs-lang-active { background: #fff; border-color: #ddd; border-bottom-color: #fff; font-weight: 600; color: #1d2327; }
#srs-reviews-box .srs-row { margin: 8px 0; }
#srs-reviews-box label { display:block; font-weight:600; margin-bottom:4px; }
#srs-reviews-box input[type="text"],
#srs-reviews-box input[type="number"],
#srs-reviews-box input[type="url"],
#srs-reviews-box input[type="date"],
#srs-reviews-box textarea { width:100%; box-sizing:border-box; }
#srs-reviews-box .srs-actions { margin: 6px 0 0; }
#srs-reviews-box hr { margin: 10px 0; }
#srs-reviews-box details.srs-optional { margin-top: 6px; }

#srs-reviews-box .srs-table { width: 100%; border-collapse: collapse; margin: 6px 0 8px; }
#srs-reviews-box .srs-table th,
#srs-reviews-box .srs-table td { padding: 4px 6px; border-bottom: 1px solid #ddd; text-align: left; }
#srs-reviews-box .srs-table th { background: #f5f5f5; font-weight: 600; }

#srs-reviews-box .srs-modal { position: fixed; inset: 0; background: rgba(0,0,0,0.4); display: none; align-items: center; justify-content: center; z-index: 10000; }
#srs-reviews-box .srs-modal.srs-modal-open { display: flex; }
#srs-reviews-box .srs-modal-dialog { background: #fff; max-width: 480px; width: 90%; padding: 16px 18px; box-shadow: 0 8px 24px rgba(0,0,0,0.2); border-radius: 4px; }
#srs-reviews-box .srs-modal-header { margin-bottom: 10px; font-weight: 600; font-size: 14px; }
#srs-reviews-box .srs-modal-footer { margin-top: 12px; text-align: right; }
#srs-reviews-box .srs-modal-footer .button { margin-left: 6px; }
CSS;

            wp_register_script('srs-admin-inline', '', [], '1.1.0', true);
            wp_enqueue_script('srs-admin-inline');
            wp_add_inline_script('srs-admin-inline', $js);

            wp_register_style('srs-admin-inline', false, [], '1.1.0');
            wp_enqueue_style('srs-admin-inline');
            wp_add_inline_style('srs-admin-inline', $css);
        }

        // List tables (edit.php for all post types) – lightweight JS + CSS
        if ($hook === 'edit.php') {
            $list_js = <<<'JS'
(function () {
  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function escText(v) {
    return v == null ? '' : String(v);
  }

  var srsLangs = (window.srsReviewsData && window.srsReviewsData.languages) || [];

  function getDefaultLang() {
    for (var i = 0; i < srsLangs.length; i++) {
      if (srsLangs[i]['default']) return srsLangs[i].code;
    }
    return '';
  }

  function buildLangTabs() {
    if (!srsLangs.length) return '';
    var html = '<div class="srs-global-lang-tabs">';
    srsLangs.forEach(function (l) {
      var cls = l['default'] ? ' srs-global-lang-active' : '';
      html += '<button type="button" class="srs-global-lang-tab' + cls + '" data-lang="' + escText(l.code) + '">' + escText(l.label) + '</button>';
    });
    html += '</div>';
    return html;
  }

  function createModal() {
    var existing = qs('.srs-global-modal');
    if (existing) return existing;

    var wrapper = document.createElement('div');
    wrapper.className = 'srs-global-modal';
    wrapper.setAttribute('aria-hidden', 'true');
    wrapper.innerHTML =
      '<div class="srs-global-dialog">' +
        '<div class="srs-global-header">Reviews for <span class="srs-global-title"></span></div>' +
        buildLangTabs() +
        '<div class="srs-global-body">' +
          '<div class="srs-global-error" style="display:none;"></div>' +
          '<table class="srs-global-table">' +
            '<thead><tr>' +
              '<th>#</th><th>Author</th><th>Rating</th><th>Date</th><th>Body</th><th>Actions</th>' +
            '</tr></thead>' +
            '<tbody class="srs-global-tbody"></tbody>' +
          '</table>' +
          '<div class="srs-global-actions">' +
            '<button type="button" class="button srs-global-add">+ Add review</button>' +
            '<span class="srs-global-actions-right">' +
              '<button type="button" class="button srs-global-copy">Copy all</button> ' +
              '<button type="button" class="button srs-global-paste">Paste</button>' +
            '</span>' +
          '</div>' +
        '</div>' +
        '<div class="srs-global-footer">' +
          '<span class="srs-global-status" style="margin-right:auto;"></span>' +
          '<button type="button" class="button srs-global-cancel">Close</button>' +
          '<button type="button" class="button button-primary srs-global-save">Save changes</button>' +
        '</div>' +
      '</div>';

    document.body.appendChild(wrapper);
    return wrapper;
  }

  function loadReviews(modal, lang) {
    var postId = modal.dataset.postId;
    var tbody = qs('.srs-global-tbody', modal);
    var errorBox = qs('.srs-global-error', modal);
    var status = qs('.srs-global-status', modal);

    tbody.innerHTML = '';
    errorBox.style.display = 'none';
    errorBox.textContent = '';
    status.textContent = 'Loading...';

    var fd = new window.FormData();
    fd.append('action', 'srs_get_reviews');
    fd.append('post_id', postId);
    fd.append('_ajax_nonce', (window.srsReviewsData && window.srsReviewsData.nonce) || '');
    if (lang) fd.append('lang', lang);

    window.fetch(ajaxurl, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    }).then(function (res) { return res.json(); }).then(function (json) {
      if (!json || !json.success) {
        errorBox.textContent = (json && json.data && json.data.message) || 'Unable to load reviews.';
        errorBox.style.display = 'block';
        status.textContent = '';
        return;
      }
      var items = json.data.reviews || [];
      items.forEach(function (r, idx) {
        appendRow(tbody, idx, r);
      });
      status.textContent = items.length ? 'Loaded ' + items.length + ' review(s).' : 'No reviews yet.';
    }).catch(function () {
      errorBox.textContent = 'Network error while loading reviews.';
      errorBox.style.display = 'block';
      status.textContent = '';
    });
  }

  function openModal(cell) {
    var postId = cell.getAttribute('data-post-id');
    var postTitle = cell.getAttribute('data-post-title') || '';
    if (!postId) return;

    var modal = createModal();
    var titleEl = qs('.srs-global-title', modal);

    titleEl.textContent = postTitle + ' (ID ' + postId + ')';

    modal.dataset.postId = postId;
    modal.dataset.cellId = cell.id || '';

    var defaultLang = getDefaultLang();
    modal.dataset.lang = defaultLang;

    qsa('.srs-global-lang-tab', modal).forEach(function (tab) {
      tab.classList.toggle('srs-global-lang-active', tab.getAttribute('data-lang') === defaultLang);
    });

    modal.classList.add('srs-global-open');
    modal.setAttribute('aria-hidden', 'false');

    loadReviews(modal, defaultLang);
  }

  function appendRow(tbody, index, data) {
    var tr = document.createElement('tr');
    tr.dataset.index = String(index);
    tr.innerHTML =
      '<td class="srs-idx"></td>' +
      '<td><input type="text" class="srs-g-author" value="' + escText(data.author) + '" /></td>' +
      '<td><input type="number" step="0.1" min="1" max="5" class="srs-g-rating" value="' + escText(data.rating) + '" /></td>' +
      '<td><input type="date" class="srs-g-date" value="' + escText(data.date) + '" /></td>' +
      '<td><textarea class="srs-g-body" rows="5">' + escText(data.body) + '</textarea></td>' +
      '<td>' +
        '<button type="button" class="button-link srs-g-up">↑</button> ' +
        '<button type="button" class="button-link srs-g-down">↓</button> ' +
        '<button type="button" class="button-link-delete srs-g-remove">Remove</button>' +
      '</td>';
    tbody.appendChild(tr);
    renumberRows(tbody);
  }

  function renumberRows(tbody) {
    qsa('tr', tbody).forEach(function (tr, idx) {
      tr.dataset.index = String(idx);
      var idxCell = qs('.srs-idx', tr);
      if (idxCell) idxCell.textContent = String(idx + 1);
    });
  }

  function collectRows(tbody) {
    var rows = [];
    qsa('tr', tbody).forEach(function (tr) {
      rows.push({
        author: qs('.srs-g-author', tr).value.trim(),
        rating: qs('.srs-g-rating', tr).value.trim(),
        date: qs('.srs-g-date', tr).value.trim(),
        body: (qs('.srs-g-body', tr).value || '').trim(),
        item_name: '',
        item_url: ''
      });
    });
    return rows;
  }

  function closeModal() {
    var modal = qs('.srs-global-modal');
    if (!modal) return;
    modal.classList.remove('srs-global-open');
    modal.setAttribute('aria-hidden', 'true');
  }

  function initList() {
    var cells = qsa('td.column-srs_reviews');
    if (!cells.length) return;

    // Add manage buttons and data attributes (if not already added by PHP)
    cells.forEach(function (cell, i) {
      cell.id = cell.id || ('srs-cell-' + i);

      // Derive post ID and title from the row
      var row = cell.closest('tr');
      if (row) {
        var m = (row.id || '').match(/^post-(\d+)$/);
        if (m && !cell.getAttribute('data-post-id')) {
          cell.setAttribute('data-post-id', m[1]);
        }
        var titleEl = qs('.row-title', row);
        if (titleEl && !cell.getAttribute('data-post-title')) {
          cell.setAttribute('data-post-title', titleEl.textContent.trim());
        }
      }

      if (!qs('.srs-manage-cell', cell)) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'button button-small srs-manage-cell';
        btn.textContent = 'Manage';
        cell.appendChild(document.createElement('br'));
        cell.appendChild(btn);
      }
    });

    document.body.addEventListener('click', function (e) {
      var manageBtn = e.target.closest('.srs-manage-cell');
      if (manageBtn) {
        var cell = manageBtn.closest('td.column-srs_reviews');
        if (cell) openModal(cell);
        return;
      }

      var modal = qs('.srs-global-modal');
      if (!modal || !modal.classList.contains('srs-global-open')) return;

      if (e.target.classList.contains('srs-global-cancel')) {
        closeModal();
        return;
      }

      if (e.target.classList.contains('srs-global-lang-tab')) {
        var newLang = e.target.getAttribute('data-lang');
        if (newLang && newLang !== modal.dataset.lang) {
          modal.dataset.lang = newLang;
          qsa('.srs-global-lang-tab', modal).forEach(function (tab) {
            tab.classList.toggle('srs-global-lang-active', tab.getAttribute('data-lang') === newLang);
          });
          loadReviews(modal, newLang);
        }
        return;
      }

      var tbody = qs('.srs-global-tbody', modal);
      var errorBox = qs('.srs-global-error', modal);
      var status = qs('.srs-global-status', modal);

      if (e.target.classList.contains('srs-global-add')) {
        appendRow(tbody, qsa('tr', tbody).length, { author: '', rating: '', date: '' });
        errorBox.style.display = 'none';
        errorBox.textContent = '';
        return;
      }

      if (e.target.classList.contains('srs-global-copy')) {
        var rows = collectRows(tbody);
        if (!rows.length) {
          status.textContent = 'Nothing to copy.';
          return;
        }
        var json = JSON.stringify(rows, null, 2);
        navigator.clipboard.writeText(json).then(function () {
          status.textContent = 'Copied ' + rows.length + ' review(s) to clipboard.';
        }).catch(function () {
          status.textContent = 'Copy failed – check browser permissions.';
        });
        return;
      }

      if (e.target.classList.contains('srs-global-paste')) {
        navigator.clipboard.readText().then(function (text) {
          var parsed;
          try { parsed = JSON.parse(text); } catch (ex) { parsed = null; }
          if (!Array.isArray(parsed) || !parsed.length) {
            errorBox.textContent = 'Clipboard does not contain valid reviews JSON.';
            errorBox.style.display = 'block';
            return;
          }
          errorBox.style.display = 'none';
          errorBox.textContent = '';
          var startIdx = qsa('tr', tbody).length;
          parsed.forEach(function (r, i) {
            appendRow(tbody, startIdx + i, {
              author: r.author || '',
              rating: r.rating != null ? String(r.rating) : '',
              date: r.date || '',
              body: r.body || ''
            });
          });
          status.textContent = 'Pasted ' + parsed.length + ' review(s). Click "Save changes" to persist.';
        }).catch(function () {
          errorBox.textContent = 'Paste failed – check browser clipboard permissions.';
          errorBox.style.display = 'block';
        });
        return;
      }

      if (e.target.classList.contains('srs-global-save')) {
        var postId = modal.dataset.postId;
        if (!postId) return;

        var rows = collectRows(tbody);
        var filtered = rows.filter(function (r) { return r.author && r.rating && r.body; });
        if (!filtered.length) {
          errorBox.textContent = 'At least one review with Author, Rating and Body is required.';
          errorBox.style.display = 'block';
          return;
        }

        errorBox.style.display = 'none';
        errorBox.textContent = '';
        status.textContent = 'Saving...';

        var payload = new window.FormData();
        payload.append('action', 'srs_save_reviews');
        payload.append('post_id', postId);
        payload.append('_ajax_nonce', (window.srsReviewsData && window.srsReviewsData.nonce) || '');
        payload.append('reviews', JSON.stringify(rows));
        if (modal.dataset.lang) payload.append('lang', modal.dataset.lang);

        window.fetch(ajaxurl, {
          method: 'POST',
          credentials: 'same-origin',
          body: payload
        }).then(function (res) { return res.json(); }).then(function (json) {
          if (!json || !json.success) {
            errorBox.textContent = (json && json.data && json.data.message) || 'Unable to save reviews.';
            errorBox.style.display = 'block';
            status.textContent = '';
            return;
          }

          status.textContent = 'Saved.';

          // Update column summary (count + avg)
          var cellId = modal.dataset.cellId;
          var cell = cellId ? document.getElementById(cellId) : null;
          if (cell) {
            var count = json.data.count || 0;
            var avg = json.data.avg || '';
            var summary = count ? (count + ' review(s), avg ' + avg) : 'No reviews';
            cell.querySelector('.srs-summary') ?
              (cell.querySelector('.srs-summary').textContent = summary) :
              (cell.textContent = summary);
          }
        }).catch(function () {
          errorBox.textContent = 'Network error while saving reviews.';
          errorBox.style.display = 'block';
          status.textContent = '';
        });

        return;
      }

      // Table row actions
      var row = e.target.closest('tr');
      if (!row || row.parentNode !== qs('.srs-global-tbody', modal)) return;

      var tbody2 = row.parentNode;
      if (e.target.classList.contains('srs-g-remove')) {
        row.remove();
        renumberRows(tbody2);
        return;
      }
      if (e.target.classList.contains('srs-g-up')) {
        var prev = row.previousElementSibling;
        if (prev) {
          tbody2.insertBefore(row, prev);
          renumberRows(tbody2);
        }
        return;
      }
      if (e.target.classList.contains('srs-g-down')) {
        var next = row.nextElementSibling;
        if (next) {
          tbody2.insertBefore(next, row);
          renumberRows(tbody2);
        }
        return;
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initList);
  } else {
    initList();
  }
})();
JS;

            $list_css = <<<'CSS'
.srs-global-modal {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.4);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 100000;
}
.srs-global-modal.srs-global-open {
  display: flex;
}
.srs-global-dialog {
  background: #fff;
  max-width: 1100px;
  width: 95%;
  max-height: 80vh;
  overflow: auto;
  padding: 16px 18px;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
  border-radius: 4px;
  box-sizing: border-box;
}
.srs-global-header {
  font-weight: 600;
  font-size: 14px;
  margin-bottom: 10px;
}
.srs-global-lang-tabs {
  display: flex;
  gap: 0;
  margin-bottom: 10px;
  border-bottom: 1px solid #ddd;
}
.srs-global-lang-tab {
  padding: 6px 14px;
  border: 1px solid transparent;
  border-bottom: none;
  background: none;
  cursor: pointer;
  margin-bottom: -1px;
  border-radius: 3px 3px 0 0;
  font-size: 13px;
  color: #555;
}
.srs-global-lang-tab:hover {
  background: #f0f0f0;
}
.srs-global-lang-tab.srs-global-lang-active {
  background: #fff;
  border-color: #ddd;
  border-bottom-color: #fff;
  font-weight: 600;
  color: #1d2327;
}
.srs-global-body {
  margin-bottom: 12px;
}
.srs-global-error {
  margin: 0 0 8px;
  padding: 6px 8px;
  background: #fce4e4;
  border-left: 3px solid #cc0000;
  color: #5d0000;
  font-size: 12px;
}
.srs-global-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 8px;
}
.srs-global-table th,
.srs-global-table td {
  padding: 4px 6px;
  border-bottom: 1px solid #ddd;
  text-align: left;
}
.srs-global-table th {
  background: #f5f5f5;
  font-weight: 600;
}
.srs-global-table th:nth-child(1),
.srs-global-table td:nth-child(1) {
  width: 40px;
  white-space: nowrap;
}
.srs-global-table th:nth-child(2),
.srs-global-table td:nth-child(2) {
  width: 22%;
}
.srs-global-table th:nth-child(3),
.srs-global-table td:nth-child(3) {
  width: 80px;
}
.srs-global-table th:nth-child(4),
.srs-global-table td:nth-child(4) {
  width: 120px;
}
.srs-global-table th:nth-child(6),
.srs-global-table td:nth-child(6) {
  width: 120px;
  white-space: nowrap;
}
.srs-global-table th:nth-child(5),
.srs-global-table td:nth-child(5) {
  width: 50%;
}
.srs-global-table input[type="text"],
.srs-global-table input[type="number"],
.srs-global-table input[type="date"] {
  width: 100%;
  box-sizing: border-box;
}
.srs-global-table textarea.srs-g-body {
  width: 100%;
  min-height: 90px;
  box-sizing: border-box;
  resize: vertical;
}
.srs-global-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.srs-global-actions-right {
  display: flex;
  gap: 4px;
}
.srs-global-footer {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
  margin-top: 4px;
}
.srs-global-status {
  font-size: 12px;
  color: #555;
}
CSS;

            wp_register_script('srs-admin-list', '', [], '1.0.1', true);
            wp_enqueue_script('srs-admin-list');
            wp_add_inline_script('srs-admin-list', $list_js);

            wp_register_style('srs-admin-list', false, [], '1.0.1');
            wp_enqueue_style('srs-admin-list');
            wp_add_inline_style('srs-admin-list', $list_css);

            wp_localize_script(
                'srs-admin-list',
                'srsReviewsData',
                [
                    'nonce'     => wp_create_nonce('srs_reviews_nonce'),
                    'languages' => self::get_languages_for_js(),
                ]
            );
        }
    }

    public static function render_metabox(\WP_Post $post): void
    {
        wp_nonce_field('srs_reviews_save', self::NONCE_KEY);

        $languages = self::get_tp_languages();
        $default_lang = self::get_tp_default_language();
        $has_multilang = count($languages) > 1;

        $reviews = self::get_reviews($post->ID);

        echo '<div id="srs-reviews-box">';
        echo '<p style="margin:0 0 8px;">Manage reviews for this page. They will be output as JSON-LD schema on the frontend.</p>';

        if ($has_multilang) {
            echo '<div class="srs-lang-tabs">';
            foreach ($languages as $lang) {
                $label = self::get_language_label($lang);
                $active = $lang === $default_lang ? ' srs-lang-active' : '';
                echo '<button type="button" class="srs-lang-tab' . $active . '" data-lang="' . esc_attr($lang) . '">' . esc_html($label) . '</button>';
            }
            echo '</div>';
            foreach ($languages as $lang) {
                $lang_reviews = self::get_reviews_for_lang($post->ID, $lang);
                echo '<input type="hidden" name="srs_reviews_lang[' . esc_attr($lang) . ']" class="srs-lang-json" data-lang="' . esc_attr($lang) . '" value="' . esc_attr(wp_json_encode($lang_reviews)) . '">';
            }
            echo '<input type="hidden" class="srs-active-lang" value="' . esc_attr($default_lang) . '">';
        }

        echo '<table class="srs-table">';
        echo '<thead><tr>';
        echo '<th>Author</th><th>Rating</th><th>Date</th><th style="width:80px;">Actions</th>';
        echo '</tr></thead>';
        echo '<tbody class="srs-table-body"></tbody>';
        echo '</table>';

        echo '<p><button type="button" class="button srs-add">+ Add review</button></p>';

        echo '<div class="srs-list" style="display:none;">';
        if ($has_multilang) {
            $init_reviews = self::get_reviews_for_lang($post->ID, $default_lang);
        } else {
            $init_reviews = $reviews;
        }
        if (!empty($init_reviews)) {
            $i = 0;
            foreach ($init_reviews as $r) {
                self::render_item_fields($i, $r);
                $i++;
            }
        }
        echo '</div>';

        // Modal dialog for adding/editing a review
        echo '<div class="srs-modal" aria-hidden="true">';
        echo '  <div class="srs-modal-dialog">';
        echo '    <div class="srs-modal-header">Review details</div>';
        echo '    <input type="hidden" class="srs-modal-index" value="">';

        echo '    <div class="srs-row">';
        echo '      <label>Author</label>';
        echo '      <input type="text" class="srs-field-author" />';
        echo '    </div>';

        echo '    <div class="srs-row">';
        echo '      <label>Rating (1-5)</label>';
        echo '      <input type="number" min="1" max="5" step="0.1" class="srs-field-rating" />';
        echo '    </div>';

        echo '    <div class="srs-row">';
        echo '      <label>Date (YYYY-MM-DD)</label>';
        echo '      <input type="date" class="srs-field-date" />';
        echo '    </div>';

        echo '    <div class="srs-row">';
        echo '      <label>Review body</label>';
        echo '      <textarea rows="6" class="srs-field-body"></textarea>';
        echo '    </div>';

        echo '    <details class="srs-optional">';
        echo '      <summary>Optional (item reviewed)</summary>';
        echo '      <div class="srs-row">';
        echo '        <label>Name</label>';
        echo '        <input type="text" class="srs-field-item-name" />';
        echo '      </div>';
        echo '      <div class="srs-row">';
        echo '        <label>URL</label>';
        echo '        <input type="url" class="srs-field-item-url" placeholder="https://..." />';
        echo '      </div>';
        echo '    </details>';

        echo '    <div class="srs-modal-footer">';
        echo '      <button type="button" class="button srs-modal-cancel">Cancel</button>';
        echo '      <button type="button" class="button button-primary srs-modal-save">Save review</button>';
        echo '    </div>';

        echo '  </div>';
        echo '</div>';

        echo '</div>';
    }

    private static function render_item_fields(int $index, array $r): void
    {
        $author = esc_attr($r['author'] ?? '');
        $rating = esc_attr($r['rating'] ?? '');
        $date   = esc_attr($r['date'] ?? '');
        $body   = esc_textarea($r['body'] ?? '');

        $item_name = esc_attr($r['item_name'] ?? '');
        $item_url  = esc_attr($r['item_url'] ?? '');

        echo '<div class="srs-item" data-index="' . intval($index) . '">';

        echo '<div class="srs-row"><label>Author</label>';
        echo '<input type="text" name="srs_reviews[' . $index . '][author]" value="' . $author . '" /></div>';

        echo '<div class="srs-row"><label>Rating (1-5)</label>';
        echo '<input type="number" min="1" max="5" step="0.1" name="srs_reviews[' . $index . '][rating]" value="' . $rating . '" /></div>';

        echo '<div class="srs-row"><label>Date (YYYY-MM-DD)</label>';
        echo '<input type="date" name="srs_reviews[' . $index . '][date]" value="' . $date . '" /></div>';

        echo '<div class="srs-row"><label>Review body</label>';
        echo '<textarea rows="3" name="srs_reviews[' . $index . '][body]">' . $body . '</textarea></div>';

        echo '<details class="srs-optional"><summary>Optional (item reviewed)</summary>';

        echo '<div class="srs-row"><label>Name</label>';
        echo '<input type="text" name="srs_reviews[' . $index . '][item_name]" value="' . $item_name . '" /></div>';

        echo '<div class="srs-row"><label>URL</label>';
        echo '<input type="url" name="srs_reviews[' . $index . '][item_url]" value="' . $item_url . '" placeholder="https://..." /></div>';

        echo '</details>';

        echo '<p class="srs-actions"><button type="button" class="button button-link-delete srs-remove">Remove</button></p>';
        echo '<hr />';
        echo '</div>';
    }

    public static function save_metabox(int $post_id): void
    {
        // Autosave / revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id)) return;

        // Permissions
        if (!current_user_can('edit_post', $post_id)) return;

        // Nonce
        if (!isset($_POST[self::NONCE_KEY]) || !wp_verify_nonce($_POST[self::NONCE_KEY], 'srs_reviews_save')) {
            return;
        }

        $lang_data = $_POST['srs_reviews_lang'] ?? null;
        if (is_array($lang_data)) {
            $valid_langs = self::get_tp_languages();
            foreach ($lang_data as $lang => $json_str) {
                if (!empty($valid_langs) && !in_array($lang, $valid_langs, true)) continue;
                $decoded = json_decode(wp_unslash($json_str), true);
                if (!is_array($decoded)) $decoded = [];
                $clean = self::sanitize_reviews_array($decoded);
                $meta_key = self::meta_key_for_lang($lang);
                if (empty($clean)) {
                    delete_post_meta($post_id, $meta_key);
                } else {
                    update_post_meta($post_id, $meta_key, wp_json_encode($clean, JSON_UNESCAPED_UNICODE));
                }
            }
            return;
        }

        $raw = $_POST['srs_reviews'] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }

        $clean = self::sanitize_reviews_array($raw);

        if (empty($clean)) {
            delete_post_meta($post_id, self::META_KEY);
            return;
        }

        update_post_meta($post_id, self::META_KEY, wp_json_encode($clean, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Shared sanitization logic for reviews coming from metabox or AJAX.
     *
     * @param array $raw
     * @return array<int,array<string,mixed>>
     */
    private static function sanitize_reviews_array(array $raw): array
    {
        $clean = [];

        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }

            $author = trim((string)($row['author'] ?? ''));
            $body   = trim((string)($row['body'] ?? ''));
            $rating = trim((string)($row['rating'] ?? ''));
            $date   = trim((string)($row['date'] ?? ''));

            $item_name = trim((string)($row['item_name'] ?? ''));
            $item_url  = trim((string)($row['item_url'] ?? ''));

            // Minimal required for schema Review:
            if ($author === '' || $body === '' || $rating === '') {
                continue;
            }

            $rating_float = floatval(str_replace(',', '.', $rating));
            if ($rating_float < 1 || $rating_float > 5) {
                continue;
            }

            // Date: allow empty, but if provided validate basic format
            if ($date !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
                $date = '';
            }

            // URL optional, validate
            if ($item_url !== '' && !filter_var($item_url, FILTER_VALIDATE_URL)) {
                $item_url = '';
            }

            $clean[] = [
                'author'    => sanitize_text_field($author),
                'rating'    => $rating_float,
                'date'      => $date,
                'body'      => wp_kses_post($body),
                'item_name' => sanitize_text_field($item_name),
                'item_url'  => esc_url_raw($item_url),
            ];
        }

        return $clean;
    }

    /**
     * Register "Reviews" column on all public post types.
     */
    public static function register_admin_columns(): void
    {
        $types = get_post_types(['public' => true], 'names');
        foreach ($types as $type) {
            add_filter("manage_{$type}_posts_columns", [__CLASS__, 'add_admin_column']);
            add_action("manage_{$type}_posts_custom_column", [__CLASS__, 'render_admin_column'], 10, 2);
        }
    }

    public static function add_admin_column(array $columns): array
    {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['srs_reviews'] = __('Reviews', 'srs');
            }
        }
        if (!isset($new['srs_reviews'])) {
            $new['srs_reviews'] = __('Reviews', 'srs');
        }
        return $new;
    }

    public static function render_admin_column(string $column, int $post_id): void
    {
        if ($column !== 'srs_reviews') {
            return;
        }

        $reviews = self::get_reviews($post_id);
        $count = count($reviews);
        $avg = '';
        if ($count > 0) {
            $sum = 0.0;
            foreach ($reviews as $r) {
                $sum += (float)($r['rating'] ?? 0);
            }
            $avg = number_format($sum / $count, 1);
        }

        $summary = $count ? sprintf(_n('%d review, avg %s', '%d reviews, avg %s', $count, 'srs'), $count, $avg) : __('No reviews', 'srs');

        printf(
            '<span class="srs-summary" data-post-id="%d" data-post-title="%s">%s</span>',
            (int)$post_id,
            esc_attr(get_the_title($post_id)),
            esc_html($summary)
        );
    }

    /**
     * AJAX: return reviews for a given post ID.
     */
    public static function ajax_get_reviews(): void
    {
        check_ajax_referer('srs_reviews_nonce', '_ajax_nonce');

        $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message' => __('Invalid post.', 'srs')]);
        }

        $lang = isset($_POST['lang']) ? sanitize_text_field($_POST['lang']) : '';
        $languages = self::get_tp_languages();

        if ($lang !== '' && count($languages) > 1) {
            $reviews = self::get_reviews_for_lang($post_id, $lang);
        } else {
            $reviews = self::get_reviews($post_id);
        }

        wp_send_json_success(['reviews' => $reviews]);
    }

    /**
     * AJAX: save reviews from list table modal.
     */
    public static function ajax_save_reviews(): void
    {
        check_ajax_referer('srs_reviews_nonce', '_ajax_nonce');

        $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message' => __('Invalid post.', 'srs')]);
        }

        $lang = isset($_POST['lang']) ? sanitize_text_field($_POST['lang']) : '';
        $languages = self::get_tp_languages();
        $use_lang = ($lang !== '' && count($languages) > 1);
        $meta_key = $use_lang ? self::meta_key_for_lang($lang) : self::META_KEY;

        $raw_json = isset($_POST['reviews']) ? (string)wp_unslash($_POST['reviews']) : '';
        $decoded = $raw_json !== '' ? json_decode($raw_json, true) : [];
        if (!is_array($decoded)) {
            wp_send_json_error(['message' => __('Invalid payload.', 'srs')]);
        }

        $clean = self::sanitize_reviews_array($decoded);

        if (empty($clean)) {
            delete_post_meta($post_id, $meta_key);
            wp_send_json_success(['count' => 0, 'avg' => '']);
        }

        update_post_meta($post_id, $meta_key, wp_json_encode($clean, JSON_UNESCAPED_UNICODE));

        $count = count($clean);
        $sum = 0.0;
        foreach ($clean as $r) {
            $sum += (float)($r['rating'] ?? 0);
        }
        $avg = $count > 0 ? number_format($sum / $count, 1) : '';

        wp_send_json_success([
            'count' => $count,
            'avg'   => $avg,
        ]);
    }

    private static function get_reviews(int $post_id): array
    {
        $json = get_post_meta($post_id, self::META_KEY, true);
        if (!$json) return [];

        $arr = json_decode((string)$json, true);
        return is_array($arr) ? $arr : [];
    }

    private static function get_tp_languages(): array
    {
        $settings = get_option('trp_settings');
        if (!$settings || empty($settings['translation-languages'])) {
            return [];
        }
        return array_values((array) $settings['translation-languages']);
    }

    private static function get_tp_default_language(): string
    {
        $settings = get_option('trp_settings');
        return !empty($settings['default-language']) ? $settings['default-language'] : get_locale();
    }

    private static function get_language_label(string $locale): string
    {
        if (function_exists('locale_get_display_language')) {
            $name = locale_get_display_language($locale, $locale);
            if ($name && $name !== $locale) {
                return ucfirst($name);
            }
        }
        return $locale;
    }

    private static function meta_key_for_lang(string $lang): string
    {
        $default = self::get_tp_default_language();
        if ($lang === $default || $lang === '') {
            return self::META_KEY;
        }
        return self::META_KEY . '_' . $lang;
    }

    private static function get_reviews_for_lang(int $post_id, string $lang): array
    {
        $key = self::meta_key_for_lang($lang);
        $json = get_post_meta($post_id, $key, true);
        if (!$json) return [];
        $arr = json_decode((string)$json, true);
        return is_array($arr) ? $arr : [];
    }

    private static function get_languages_for_js(): array
    {
        $languages = self::get_tp_languages();
        if (count($languages) < 2) return [];
        $default = self::get_tp_default_language();
        $result = [];
        foreach ($languages as $code) {
            $result[] = [
                'code'    => $code,
                'label'   => self::get_language_label($code),
                'default' => ($code === $default),
            ];
        }
        return $result;
    }

    public static function output_jsonld(): void
    {
        if (!is_singular()) return;

        $post_id = get_queried_object_id();
        if (!$post_id) return;

        $languages = self::get_tp_languages();
        if (count($languages) > 1) {
            $current_lang = get_locale();
            $reviews = self::get_reviews_for_lang($post_id, $current_lang);
            if (empty($reviews)) {
                $reviews = self::get_reviews($post_id);
            }
        } else {
            $reviews = self::get_reviews($post_id);
        }
        if (empty($reviews)) return;

        $page_url = get_permalink($post_id);

        $review_nodes = [];
        foreach ($reviews as $r) {
            // Default: treat as Organization so that it matches
            // Google's supported Review targets (e.g. LocalBusiness/Organization/Product...)
            $itemReviewed = [
                '@type' => 'Organization',
                '@id'   => $page_url,
                'url'   => $page_url,
                'name'  => get_the_title($post_id),
            ];

            // Optional override of reviewed item
            if (!empty($r['item_url']) || !empty($r['item_name'])) {
                $itemReviewed = [
                    '@type' => 'Thing',
                ];
                if (!empty($r['item_url'])) {
                    $itemReviewed['url'] = $r['item_url'];
                }
                if (!empty($r['item_name'])) {
                    $itemReviewed['name'] = $r['item_name'];
                }
            }

            $node = [
                '@type' => 'Review',
                'itemReviewed' => $itemReviewed,
                'author' => [
                    '@type' => 'Person',
                    'name'  => (string)($r['author'] ?? ''),
                ],
                'reviewBody' => wp_strip_all_tags((string)($r['body'] ?? '')),
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => (string)($r['rating'] ?? ''),
                    'bestRating'  => '5',
                    'worstRating' => '1',
                ],
            ];

            if (!empty($r['date'])) {
                $node['datePublished'] = $r['date'];
            }

            $review_nodes[] = $node;
        }

        // Output as @graph with multiple Review nodes (simple + valid)
        $jsonld = [
            '@context' => 'https://schema.org',
            '@graph'   => $review_nodes,
        ];

        echo "\n" . '<script type="application/ld+json">' . wp_json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }
}

SRS_Simple_Reviews_Schema::init();
