{{-- One follow-up in the campaign form. $index: a number, or __INDEX__ in the empty row that public/js/campaign-follow-ups.js copies. --}}
@php
    $row = $row ?? [];
    $field = is_int($index) ? "follow_ups.{$index}" : null;
    $templateError = $field ? $errors->first("{$field}.template_id") : '';
    $waitError = $field ? $errors->first("{$field}.wait_days") : '';
@endphp
<div class="border rounded p-2 mb-2" data-follow-up-row>
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-auto fw-semibold small" data-follow-up-title>Follow-up {{ is_int($index) ? $index + 1 : '' }}</div>
        <div class="col-12 col-md">
            <label class="form-label small mb-1" for="fu-template-{{ $index }}">Template</label>
            <select id="fu-template-{{ $index }}" name="follow_ups[{{ $index }}][template_id]" @class(['form-select form-select-sm', 'is-invalid' => $templateError]) required>
                <option value="">Choose a template…</option>
                @foreach ($templates as $template)
                    <option value="{{ $template->id }}" @selected((int) ($row['template_id'] ?? 0) === $template->id)>{{ $template->name }}</option>
                @endforeach
            </select>
            @if ($templateError)<div class="invalid-feedback">{{ $templateError }}</div>@endif
        </div>
        <div class="col-8 col-md-3">
            <label class="form-label small mb-1" for="fu-wait-{{ $index }}">If no reply after</label>
            <div class="input-group input-group-sm has-validation">
                <input id="fu-wait-{{ $index }}" type="number" min="1" max="{{ \App\Models\CampaignFollowUp::MAX_WAIT_DAYS }}" step="1"
                       name="follow_ups[{{ $index }}][wait_days]" value="{{ $row['wait_days'] ?? 3 }}" @class(['form-control', 'is-invalid' => $waitError]) required>
                <span class="input-group-text">days</span>
                @if ($waitError)<div class="invalid-feedback">{{ $waitError }}</div>@endif
            </div>
        </div>
        <div class="col-4 col-md-auto text-end">
            <button type="button" class="btn btn-sm btn-outline-danger" data-follow-up-remove aria-label="Remove this follow-up" title="Remove">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    </div>
</div>
