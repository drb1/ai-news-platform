<nav class="edition-switch" aria-label="Language">
    <a href="{{ \App\Themes\Edition::switchUrl(false) }}" lang="ne" @if(!\App\Themes\Edition::english()) aria-current="true" @endif>ने</a>
    <a href="{{ \App\Themes\Edition::switchUrl(true) }}" lang="en" @if(\App\Themes\Edition::english()) aria-current="true" @endif>EN</a>
</nav>