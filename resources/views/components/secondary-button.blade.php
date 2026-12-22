<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center px-4 py-2 bg-control border border-line-strong rounded-md font-semibold text-xs text-ink uppercase tracking-widest shadow-sm hover:bg-control-hover focus:outline-none focus:ring-2 focus:ring-link focus:ring-offset-2 focus:ring-offset-panel disabled:opacity-25 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
