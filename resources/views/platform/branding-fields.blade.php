@php
 $primary=old('primary_color',$brand['accent']??\App\Editorial\PublisherBranding::PRIMARY);
 $secondary=old('secondary_color',$brand['header']??\App\Editorial\PublisherBranding::SECONDARY);
@endphp
<fieldset data-branding-fields class="branding-fields">
 <legend>Publisher branding</legend>
 <p class="muted">These colours and the logo are shared by the public website and newsroom. The logo also supplies the news image watermark. You can change them later.</p>
 <div class="fields">
  <label>Publisher logo<input type="file" name="logo_upload" accept="image/png,image/jpeg,image/webp" data-brand-logo><small>PNG, JPEG or WebP; maximum 5 MB and 4096 × 4096 px. Transparent PNG recommended.</small></label>
  <div><label>Primary colour (buttons, links, highlights)<span class="branding-color-input"><input type="color" data-color-picker value="{{ \App\Themes\Design::color($primary,\App\Editorial\PublisherBranding::PRIMARY) }}"><input type="text" name="primary_color" value="{{ $primary }}" pattern="#[0-9a-fA-F]{6}" maxlength="7" required data-color-code aria-label="Primary colour HEX code"></span></label></div>
  <div><label>Secondary colour (navigation, header, footer)<span class="branding-color-input"><input type="color" data-color-picker value="{{ \App\Themes\Design::color($secondary,\App\Editorial\PublisherBranding::SECONDARY) }}"><input type="text" name="secondary_color" value="{{ $secondary }}" pattern="#[0-9a-fA-F]{6}" maxlength="7" required data-color-code aria-label="Secondary colour HEX code"></span></label></div>
 </div>
 <div class="branding-preview" data-brand-preview style="--preview-primary:{{ \App\Themes\Design::color($primary,\App\Editorial\PublisherBranding::PRIMARY) }};--preview-secondary:{{ \App\Themes\Design::color($secondary,\App\Editorial\PublisherBranding::SECONDARY) }};--preview-primary-ink:{{ \App\Themes\Design::ink($primary) }};--preview-secondary-ink:{{ \App\Themes\Design::ink($secondary) }}">
  <div class="branding-preview-header"><img data-brand-image alt="Logo preview" hidden><strong>Publisher website / CMS</strong></div>
  <div class="branding-preview-body"><span>News and editorial content</span><b class="branding-preview-button">Primary action</b></div>
 </div>
</fieldset>
