<button {{ $attributes->merge([
    'type' => 'button',
    'class' => 'inline-flex items-center justify-center rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 transition hover:bg-ink-100 disabled:opacity-25',
]) }}>
    {{ $slot }}
</button>
