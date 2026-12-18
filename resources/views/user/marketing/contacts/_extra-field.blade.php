<div class="row g-2 mb-2" data-extra-field>
    <div class="col-5 col-md-4">
        <input type="text" name="extra_names[]" value="{{ $name }}" maxlength="40" class="form-control" placeholder="Field name" aria-label="Field name" list="extra-field-names">
    </div>
    <div class="col">
        <input type="text" name="extra_values[]" value="{{ $value }}" maxlength="500" class="form-control" placeholder="Value" aria-label="Value">
    </div>
    <div class="col-auto">
        <button type="button" class="btn btn-outline-secondary" data-remove-field aria-label="Remove this field" title="Remove this field">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
</div>
