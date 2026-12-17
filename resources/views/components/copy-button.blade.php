@props(['value'])

<button type="button" {{ $attributes->class(['btn btn-sm btn-outline-secondary copy-btn']) }} data-copy="{{ $value }}" title="Copy" aria-label="Copy to clipboard">
    <i class="bi bi-clipboard"></i>
</button>
