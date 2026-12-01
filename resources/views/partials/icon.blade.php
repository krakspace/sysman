<svg class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
    @isset($iconId) id="{{ $iconId }}" @endisset
    @if ($iconHidden ?? false) hidden @endif>
    <path d="{{ $path }}"/>
</svg>
