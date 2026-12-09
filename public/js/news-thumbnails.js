(() => {
 const selector = 'img[data-news-thumbnail]';
 const placeholder = '/images/news-placeholder.svg';
 function fail(img) {
  // If the selected derivative fails, retry the existing protected full-size src.
  if (img.hasAttribute('srcset')) { img.removeAttribute('srcset'); img.removeAttribute('sizes'); return; }
  let choices;
  try { choices = JSON.parse(img.dataset.thumbnailFallbacks || '[]'); } catch { choices = []; }
  if (!Array.isArray(choices)) choices = [];
  const current = img.getAttribute('src');
  const next = choices.shift();
  img.dataset.thumbnailFallbacks = JSON.stringify(choices);
  if (!next || next === current) {
   if (choices.length) return fail(img);
   if (current !== placeholder) {
    img.classList.add('is-logo-fallback');
    img.src = placeholder;
   }
   return;
  }
  img.classList.toggle('is-logo-fallback', next === img.dataset.thumbnailLogo || next === placeholder);
  img.src = next;
 }
 // Capture image errors, including a replaced video-showcase thumbnail.
 document.addEventListener('error', event => {
  if (event.target instanceof HTMLImageElement && event.target.matches(selector)) fail(event.target);
 }, true);
 for (const img of document.querySelectorAll(selector)) {
  if (img.complete && !img.naturalWidth && img.getAttribute('src')) fail(img);
 }
})();
