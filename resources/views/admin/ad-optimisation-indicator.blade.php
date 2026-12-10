@php($phase=$state['status']??'Unavailable')
<div class="ad-optimisation-indicator" data-optimisation-indicator data-phase="{{ $phase }}" role="status" aria-live="polite">
 <span class="ad-loading-spinner" aria-hidden="true" data-optimisation-spinner @if($phase!=='Running') hidden @endif></span>
 <span data-optimisation-label>{{ $phase }}</span>
</div>
