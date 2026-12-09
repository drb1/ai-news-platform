(() => {
 const form = document.querySelector('[data-media-upload]');
 if (!form || !window.XMLHttpRequest || !window.FormData) return;
 const file = form.querySelector('input[type="file"]');
 const button = form.querySelector('[data-upload-submit]');
 const label = form.querySelector('[data-upload-label]');
 const spinner = form.querySelector('[data-upload-spinner]');
 const panel = form.querySelector('[data-upload-progress]');
 const bar = panel.querySelector('progress');
 const status = form.querySelector('[data-upload-status]');
 const error = form.querySelector('[data-upload-error]');
 const limit = 10 * 1024 * 1024;
 let busy = false;
 function showError(message) {
  error.textContent = message;
  error.hidden = false;
 }
 function reset() {
  busy = false;
  button.disabled = false;
  spinner.hidden = true;
  label.textContent = 'Upload';
  form.removeAttribute('aria-busy');
 }
 file.addEventListener('change', () => {
  if (busy) return;
  error.hidden = true;
  panel.hidden = true;
  if (file.files[0]?.size > limit) showError('Choose a file no larger than 10 MB.');
 });
 form.addEventListener('submit', event => {
  event.preventDefault();
  if (busy) return;
  error.hidden = true;
  if (!form.reportValidity()) return;
  if (file.files[0]?.size > limit) {
   showError('Choose a file no larger than 10 MB.');
   return;
  }
  const data = new FormData(form);
  const xhr = new XMLHttpRequest();
  busy = true;
  button.disabled = true;
  spinner.hidden = false;
  label.textContent = 'Uploading…';
  form.setAttribute('aria-busy', 'true');
  panel.hidden = false;
  bar.value = 0;
  status.textContent = 'Uploading: 0%';
  function failed(message) {
   reset();
   panel.hidden = true;
   showError(message);
  }
  xhr.open('POST', form.action);
  xhr.setRequestHeader('Accept', 'application/json');
  xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
  // Keep upload progress separate from the server-side storage/database phase.
  xhr.upload.addEventListener('progress', event => {
   if (!event.lengthComputable) {
    bar.removeAttribute('value');
    status.textContent = 'Uploading file…';
    return;
   }
   const percent = Math.min(100, Math.floor(event.loaded / event.total * 100));
   bar.value = percent;
   status.textContent = 'Uploading: ' + percent + '%';
  });
  xhr.upload.addEventListener('load', () => {
   bar.removeAttribute('value');
   status.textContent = 'File transferred. Saving to the media library…';
   label.textContent = 'Saving…';
  });
  xhr.addEventListener('load', () => {
   let result = null;
   try { result = JSON.parse(xhr.responseText); } catch {}
   if (xhr.status === 201 && result?.uploaded === true && result.redirect) {
    let destination;
    try { destination = new URL(result.redirect, location.href); } catch {}
    if (!destination || destination.origin !== location.origin) {
     failed('The upload was saved, but navigation failed. Refresh the media library.');
     return;
    }
    bar.value = 100;
    status.textContent = 'Upload complete.';
    label.textContent = 'Uploaded';
    spinner.hidden = true;
    location.assign(destination.href);
    return;
   }
   if (xhr.status === 422) {
    const messages = Object.values(result?.errors || {}).flat().filter(v => typeof v === 'string');
    failed(messages.length ? messages.join(' ') : 'Check the selected image and form fields.');
   } else if (xhr.status === 413) {
    failed('The server rejected the file size. Choose a smaller image or contact the administrator.');
   } else if ([401, 403, 419].includes(xhr.status)) {
    failed('Your session or permissions may have changed. Refresh the page and sign in again if needed.');
   } else if (xhr.status === 429) {
    failed('Too many uploads. Try again later.');
   } else {
    failed('Upload could not be confirmed. Check the media library before retrying.');
   }
  });
  xhr.addEventListener('error', () => failed('Connection interrupted. Check the media library before retrying.'));
  xhr.addEventListener('abort', () => failed('Upload interrupted. Check the media library before retrying.'));
  xhr.addEventListener('timeout', () => failed('Upload timed out. Check the media library before retrying.'));
  try { xhr.send(data); } catch { failed('Upload could not be started.'); }
 });
 // Restore the controls if the browser returns via its back/forward cache.
 window.addEventListener('pageshow', event => {
  if (event.persisted && !busy) reset();
 });
})();
