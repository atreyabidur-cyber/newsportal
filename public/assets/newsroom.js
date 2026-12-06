document.addEventListener('DOMContentLoaded', () => {
  const $ = (selector, root = document) => root.querySelector(selector);
  const editor = $('#story-editor');
  const form = $('#story-form');
  const bodyField = $('#story-body');
  const excerptField = $('#story-excerpt');
  const titleField = $('#story-title');
  const idField = $('#story-id');
  const autosaveLabel = $('#autosave-status');

  function syncEditor() {
    if (!editor || !bodyField) return;
    bodyField.value = editor.innerHTML.trim();
    const text = editor.innerText.replace(/\s+/g, ' ').trim();
    if (excerptField && !excerptField.dataset.touched) excerptField.value = text.slice(0, 240);
    const count = $('#word-count');
    if (count) count.textContent = `${text ? text.split(/\s+/).length : 0} शब्द`;
  }

  async function uploadMedia(file) {
    const data = new FormData();
    data.append('csrf', window.NishCMS?.csrf || '');
    let uploadFile = file;
    if (file.type.startsWith('image/')) uploadFile = await convertToWebp(file);
    data.append('media', uploadFile, uploadFile.name || 'image.webp');
    const response = await fetch('/admin/media-upload.php', { method: 'POST', body: data, credentials: 'same-origin' });
    const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Upload failed.');
    return result;
  }

  async function convertToWebp(file) {
    if (!('createImageBitmap' in window)) throw new Error('This browser cannot convert images to WebP. Use a recent version of Chrome or Edge.');
    const bitmap = await createImageBitmap(file);
    const canvas = document.createElement('canvas'); canvas.width = bitmap.width; canvas.height = bitmap.height;
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Could not prepare this image.');
    context.drawImage(bitmap, 0, 0); bitmap.close();
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.9));
    if (!blob || blob.type !== 'image/webp') throw new Error('WebP conversion failed. Please try another image.');
    const base = file.name.replace(/\.[^.]+$/, '') || 'image';
    return new File([blob], `${base}.webp`, { type: 'image/webp', lastModified: Date.now() });
  }

  function chooseMedia(kind, callback) {
    const picker = document.createElement('input');
    picker.type = 'file';
    picker.accept = kind === 'image' ? 'image/jpeg,image/png,image/webp,image/gif' : kind === 'audio' ? 'audio/mpeg,audio/ogg,audio/wav' : 'video/mp4,video/webm';
    picker.onchange = async () => {
      const file = picker.files?.[0];
      if (!file) return;
      const label = autosaveLabel;
      if (label) label.textContent = 'Uploading media…';
      try {
        const result = await uploadMedia(file);
        if (callback) callback(result);
        if (label) label.textContent = 'Media uploaded';
      } catch (error) {
        if (label) label.textContent = error.message;
        alert(error.message);
      }
    };
    picker.click();
  }

  async function autosave() {
    if (!form || !titleField || !titleField.value.trim()) return false;
    syncEditor();
    const data = new FormData();
    data.append('csrf', window.NishCMS?.csrf || '');
    data.append('id', idField?.value || '0');
    data.append('title', titleField.value.trim());
    data.append('body', bodyField?.value || '');
    data.append('excerpt', excerptField?.value || '');
    if (autosaveLabel) autosaveLabel.textContent = 'Saving preview…';
    try {
      const response = await fetch('?ajax=autosave', { method: 'POST', body: data, credentials: 'same-origin' });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Could not save preview.');
      if (idField) idField.value = result.id;
      if (autosaveLabel) autosaveLabel.textContent = `Autosaved at ${result.time}`;
      return true;
    } catch (error) {
      if (autosaveLabel) autosaveLabel.textContent = error.message;
      return false;
    }
  }

  if (editor && form) {
    syncEditor();
    editor.addEventListener('input', () => { syncEditor(); if (autosaveLabel) autosaveLabel.textContent = 'परिवर्तन बाँकी छ'; });
    if (excerptField) excerptField.addEventListener('input', () => { excerptField.dataset.touched = '1'; });
    form.addEventListener('submit', syncEditor);

    document.querySelectorAll('.cms-rich-toolbar [data-command]').forEach(control => {
      const apply = () => {
        editor.focus();
        const command = control.dataset.command;
        const value = control.dataset.value || control.value || null;
        if (command === 'foreColor') document.execCommand('styleWithCSS', false, true);
        document.execCommand(command, false, value);
        syncEditor();
      };
      control.addEventListener(control.tagName === 'SELECT' || control.type === 'color' ? 'change' : 'click', apply);
    });
    document.querySelectorAll('.cms-rich-toolbar [data-action]').forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.action;
      editor.focus();
      if (action === 'undo' || action === 'redo') document.execCommand(action, false, null);
      if (action === 'link') {
        const selection = window.getSelection();
        const savedRange = selection?.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
        const url = prompt('Link URL (https:// or a site path starting with /)');
        if (url && (/^https:\/\//i.test(url) || url.startsWith('/'))) {
          editor.focus();
          if (savedRange) { selection.removeAllRanges(); selection.addRange(savedRange); }
          document.execCommand('createLink', false, url);
        }
      }
      if (action === 'table') document.execCommand('insertHTML', false, '<table><tbody><tr><th>शीर्षक</th><th>विवरण</th></tr><tr><td>यहाँ लेख्नुहोस्</td><td>यहाँ लेख्नुहोस्</td></tr></tbody></table><p><br></p>');
      if (action === 'image') {
        const selection = window.getSelection();
        const savedRange = selection?.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
        openMediaPicker(media => {
          editor.focus();
          const image = document.createElement('img');
          image.src = media.url;
          image.alt = '';
          image.loading = 'lazy';
          image.decoding = 'async';
          image.className = 'cms-inline-inserted-image';
          if (savedRange && editor.contains(savedRange.commonAncestorContainer)) {
            selection?.removeAllRanges();
            selection?.addRange(savedRange);
            savedRange.deleteContents();
            savedRange.insertNode(image);
            const spacer = document.createElement('br');
            image.after(spacer, document.createElement('br'));
            const caret = document.createRange();
            caret.setStartAfter(spacer.nextSibling);
            caret.collapse(true);
            selection?.removeAllRanges();
            selection?.addRange(caret);
          } else {
            editor.append(image, document.createElement('br'), document.createElement('br'));
          }
          syncEditor();
        });
      }
      if (action === 'video') chooseMedia('video', media => document.execCommand('insertHTML', false, `<p><video controls preload="metadata" src="${media.url}"></video></p><p><br></p>`));
      syncEditor();
    }));

    document.querySelector('[data-upload="audio"]')?.addEventListener('click', () => {
      chooseMedia('audio', media => {
        const narration = $('input[name="narration_url"]');
        if (narration) narration.value = media.url;
      });
    });

    document.querySelectorAll('#preview-story,[data-preview-trigger]').forEach(previewButton => previewButton.addEventListener('click', async () => {
      const previewWindow = window.open('about:blank', '_blank');
      const ok = await autosave();
      if (ok && idField?.value) {
        if (previewWindow) previewWindow.location = `?tab=preview&id=${encodeURIComponent(idField.value)}`;
        else window.location = `?tab=preview&id=${encodeURIComponent(idField.value)}`;
      } else previewWindow?.close();
    }));

    let autosaveTimer = window.setInterval(autosave, 25000);
    window.addEventListener('beforeunload', event => {
      if (autosaveLabel?.textContent.includes('परिवर्तन बाँकी')) { event.preventDefault(); event.returnValue = ''; }
    });
    document.addEventListener('visibilitychange', () => { if (document.hidden) autosave(); });
    form.addEventListener('submit', () => window.clearInterval(autosaveTimer));
  }

  const mediaDialog = $('#cms-media-dialog');
  const mediaGrid = $('#media-picker-grid');
  const mediaStatus = $('#media-picker-status');
  let mediaCallback = null;
  let mediaItemsCache = null;
  let mediaItemsPromise = null;
  let filteredMedia = [];
  let renderedMedia = 0;
  let libraryRequest = 0;
  const mediaBatchSize = 48;
  function renderMediaBatch(requestId = libraryRequest) {
    if (!mediaGrid || requestId !== libraryRequest) return;
    const end = Math.min(renderedMedia + mediaBatchSize, filteredMedia.length);
    const fragment = document.createDocumentFragment();
    for (; renderedMedia < end; renderedMedia++) {
      const item = filteredMedia[renderedMedia];
      const button = document.createElement('button'); button.type = 'button'; button.className = 'cms-picker-item';
      const img = document.createElement('img'); img.loading = 'lazy'; img.decoding = 'async'; img.src = item.thumbnail || item.url; img.alt = '';
      const label = document.createElement('span'); label.textContent = item.name;
      button.append(img, label); button.addEventListener('click', () => { mediaCallback?.(item); mediaDialog?.close(); }); fragment.append(button);
    }
    mediaGrid.append(fragment);
    if (mediaSentinel) mediaGrid.append(mediaSentinel);
    if (mediaStatus) mediaStatus.textContent = `${filteredMedia.length.toLocaleString()} images · ${renderedMedia.toLocaleString()} loaded`;
  }
  const mediaSentinel = $('#media-picker-sentinel');
  if ('IntersectionObserver' in window && mediaSentinel) {
    const mediaObserver = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting) && renderedMedia < filteredMedia.length) renderMediaBatch();
    }, { root: mediaGrid, rootMargin: '420px 0px' });
    mediaObserver.observe(mediaSentinel);
  }
  async function loadLibrary(query = '') {
    if (!mediaGrid) return;
    const requestId = ++libraryRequest;
    mediaGrid.innerHTML = ''; if (mediaSentinel) mediaGrid.append(mediaSentinel); renderedMedia = 0;
    if (mediaStatus) mediaStatus.textContent = mediaItemsCache ? 'Searching image names…' : 'Loading the image index…';
    try {
      if (!mediaItemsCache) {
        if (!mediaItemsPromise) mediaItemsPromise = fetch('/admin/media-library.php', { credentials: 'same-origin' }).then(async response => {
          const result = await response.json(); if (!response.ok) throw new Error(result.error || 'Could not load the image index.');
          return result.items || [];
        });
        try { mediaItemsCache = await mediaItemsPromise; } finally { mediaItemsPromise = null; }
      }
      if (requestId !== libraryRequest) return;
      const needle = query.trim().toLocaleLowerCase();
      filteredMedia = needle ? mediaItemsCache.filter(item => item.name.toLocaleLowerCase().startsWith(needle)) : mediaItemsCache;
      if (!filteredMedia.length) { if (mediaStatus) mediaStatus.textContent = 'No matching original images found.'; return; }
      renderMediaBatch(requestId);
    } catch (error) { if (mediaStatus) mediaStatus.textContent = error.message; }
  }
  function openMediaPicker(callback) {
    if (!mediaDialog) { alert('The image library is unavailable.'); return; }
    mediaCallback = callback; mediaDialog.showModal(); loadLibrary($('#media-search')?.value || '');
  }
  $('#open-media-library')?.addEventListener('click', () => openMediaPicker(media => {
    const field = $('#featured-image'); if (field) field.value = media.url;
    const button = $('#open-media-library');
    if (button) { button.replaceChildren(); const img = document.createElement('img'); img.className = 'cms-preview-image'; img.id = 'featured-preview'; img.src = media.url; img.alt = 'Featured image'; button.append(img); const label = document.createElement('span'); label.textContent = 'Change image'; button.append(label); }
  }));
  document.querySelectorAll('[data-ad-image-input]').forEach(button => button.addEventListener('click', () => {
    openMediaPicker(media => {
      const field = document.getElementById(button.dataset.adImageInput || '');
      const preview = document.getElementById(button.dataset.adPreview || '');
      if (field) { field.value = media.url; field.dispatchEvent(new Event('input', { bubbles: true })); }
      if (preview) { preview.src = media.url; preview.hidden = false; }
    });
  }));
  document.querySelectorAll('.cms-ad-image-input').forEach(field => field.addEventListener('input', () => {
    const preview = field.closest('.cms-ad-add-form')?.querySelector('.cms-ad-add-preview img');
    if (preview && field.value.trim()) { preview.src = field.value.trim(); preview.hidden = false; }
    else if (preview) { preview.removeAttribute('src'); preview.hidden = true; }
  }));
  document.querySelectorAll('[data-close-media]').forEach(button => button.addEventListener('click', () => mediaDialog?.close()));
  let searchTimer;
  $('#media-search')?.addEventListener('input', event => { clearTimeout(searchTimer); searchTimer = setTimeout(() => loadLibrary(event.target.value), 55); });
  $('#media-picker-upload')?.addEventListener('change', async event => {
    const file = event.target.files?.[0]; if (!file) return;
    if (mediaStatus) mediaStatus.textContent = 'Converting to WebP (90%) and uploading…';
    try {
      const media = await uploadMedia(file);
      const item = { name: media.name, url: media.url, thumbnail: media.url };
      if (mediaItemsCache) mediaItemsCache.unshift(item);
      mediaCallback?.(item); mediaDialog?.close();
    } catch (error) { if (mediaStatus) mediaStatus.textContent = error.message; }
    event.target.value = '';
  });
  document.querySelectorAll('input[name="publish_mode"]').forEach(input => input.addEventListener('change', () => {
    const schedule = $('.cms-schedule-field');
    if (schedule) schedule.hidden = $('input[name="publish_mode"]:checked')?.value !== 'scheduled';
    document.querySelectorAll('.cms-publish-mode label').forEach(label => label.classList.toggle('active', label.querySelector('input')?.checked ?? false));
  }));

  const featuredInput = $('input[name="image"]');
  featuredInput?.addEventListener('change', () => {
    const file = featuredInput.files?.[0];
    const image = $('#featured-preview');
    if (file && image) { image.src = URL.createObjectURL(file); image.hidden = false; }
  });

  document.querySelector('[data-upload="audio"]:not(#story-form [data-upload="audio"])')?.addEventListener('click', () => {
    const picker = $('#audio-upload');
    picker?.click();
  });

  const mediaForm = $('#media-library-upload');
  mediaForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const status = $('#media-upload-status');
    status.textContent = 'Uploading…';
    try {
      const media = await uploadMedia(mediaForm.querySelector('[name="media"]').files[0]);
      status.textContent = `${media.name} अपलोड भयो`;
      window.location.reload();
    } catch (error) { status.textContent = error.message; }
  });

  document.querySelectorAll('[data-copy-url]').forEach(button => button.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(button.dataset.copyUrl); button.textContent = 'Copied ✓'; }
    catch (_) { prompt('Media URL', button.dataset.copyUrl); }
  }));

  document.querySelectorAll('[data-check-all]').forEach(master => master.addEventListener('change', () => {
    document.querySelectorAll('input[name="ids[]"]').forEach(item => { item.checked = master.checked; });
  }));

  const categoryFilter = $('#category-filter');
  const categoryOptions = $('#category-options');
  const categoryCount = $('#category-selected-count');
  const categoryEmpty = $('#category-empty');
  const categoryModeButtons = [...document.querySelectorAll('[data-category-mode]')];
  if (categoryOptions) {
    const boxes = [...categoryOptions.querySelectorAll('input[name="categories[]"]')];
    let categoryMode = 'all';
    const applyCategoryFilters = () => {
      const query = categoryFilter?.value.trim().toLocaleLowerCase() || '';
      let visibleCount = 0;
      categoryOptions.querySelectorAll('.cms-category-option').forEach(option => {
        const box = option.querySelector('input[name="categories[]"]');
        const matchesName = (option.querySelector('[data-search]')?.dataset.search || option.textContent).toLocaleLowerCase().includes(query);
        const show = matchesName && (categoryMode !== 'selected' || Boolean(box?.checked));
        option.hidden = !show;
        if (show) visibleCount++;
      });
      if (categoryEmpty) categoryEmpty.hidden = visibleCount > 0;
    };
    const updateCategoryCount = () => {
      const count = boxes.filter(box => box.checked).length;
      if (categoryCount) categoryCount.textContent = String(count);
      applyCategoryFilters();
    };
    boxes.forEach(box => box.addEventListener('change', updateCategoryCount));
    categoryFilter?.addEventListener('input', applyCategoryFilters);
    categoryModeButtons.forEach(button => button.addEventListener('click', () => {
      categoryMode = button.dataset.categoryMode === 'selected' ? 'selected' : 'all';
      categoryModeButtons.forEach(tab => {
        const active = tab === button;
        tab.classList.toggle('active', active);
        tab.setAttribute('aria-selected', String(active));
      });
      applyCategoryFilters();
    }));
    updateCategoryCount();
  }
});
