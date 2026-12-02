<nav class="edition-switch" aria-label="Language">
    <a href="{{ \App\Themes\Edition::switchUrl(false) }}" lang="ne" aria-label="नेपाली" title="नेपाली" @if(!\App\Themes\Edition::english()) aria-current="true" @endif>ने</a>
    <a href="{{ \App\Themes\Edition::switchUrl(true) }}" lang="en" aria-label="English" title="English" @if(\App\Themes\Edition::english()) aria-current="true" @endif>EN</a>
</nav>