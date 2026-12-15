@php
    $clientMessages = array_filter(
        app('translation.loader')->load(app()->getLocale(), '*', '*'),
        fn (string $value, string $key): bool => $value !== $key,
        ARRAY_FILTER_USE_BOTH,
    );
@endphp

<script>
    window.__locale = @js(app()->getLocale());
    window.appText = (() => {
        const messages = @js($clientMessages);
        return (key, replacements = {}) => {
            if (typeof key !== 'string') return '';
            const text = Object.hasOwn(messages, key) ? messages[key] : key;
            return text.replace(/:([a-zA-Z][a-zA-Z0-9_]*)/g, (token, name) => Object.hasOwn(replacements, name) ? replacements[name] : token);
        };
    })();
</script>
