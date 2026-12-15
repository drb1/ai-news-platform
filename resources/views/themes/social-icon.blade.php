<svg viewBox="0 0 24 24" width="21" height="21" aria-hidden="true" focusable="false" fill="currentColor">
@switch($network)
    @case('facebook')<path d="M14 21v-8h3l.5-3H14V8c0-1 .3-1.5 1.7-1.5h2V3.8a21 21 0 0 0-2.6-.2c-2.7 0-4.6 1.7-4.6 4.7V10H8v3h2.5v8z"/>@break
    @case('twitter') @case('x')<path d="M4 3h4.5l5 6.6L19 3h2l-6.6 7.8L21 21h-4.5L11 13.5 4.6 21H2.5l7.6-8.9L4 3Zm3 1.5 10.3 15h1.5L8.5 4.5Z"/>@break
    @case('youtube')<rect x="2" y="5" width="20" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="m10 8 6 4-6 4Z"/>@break
    @case('instagram')<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.5" cy="6.5" r="1.2"/>@break
    @case('linkedin')<path d="M4 9h3v11H4zM5.5 4a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 0 0 0-3.6ZM10 9h3v1.5c.7-1 1.8-1.7 3.4-1.7 3.2 0 3.6 2 3.6 4.8V20h-3v-6c0-1.5-.3-2.5-1.8-2.5S13 12.7 13 14v6h-3z"/>@break
    @case('tiktok')<path d="M14 3h3c.3 2.5 1.7 4 4 4.4v3.1a8 8 0 0 1-4-1.4v6.2a5.8 5.8 0 1 1-5.8-5.8v3.2a2.6 2.6 0 1 0 2.8 2.6Z"/>@break
    @case('whatsapp')<g fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 11.7a8 8 0 0 1-11.8 7L4 20l1.2-4A8 8 0 1 1 20 11.7Z"/><path d="m9 8-1 1c.5 3.5 3 6 6.5 6.5l1-1-2-1.5-1 1c-1.5-.7-2.8-2-3.5-3.5l1-1Z"/></g>@break
    @case('telegram')<path d="m2 11 19-7-4 16-6-5-3 3v-5l9-6-11 5Z"/>@break
    @default<g fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></g>
@endswitch
</svg>
