<?php

namespace Tests\Support;

use App\Models\ContactImport;
use Illuminate\Testing\TestResponse;

/** Presses "Import" on the review page, keeping the columns as the system read them. */
trait ConfirmsContactImports
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function confirmImport(array $overrides = []): TestResponse
    {
        $import = ContactImport::latest('id')->firstOrFail();
        $columns = array_map(fn ($column) => ['field' => $column['field'], 'name' => $column['name']], $import->columns);

        return $this->put(route('marketing.contacts.import.update'), $overrides + [
            'columns' => $columns,
            'action' => 'import',
        ] + ($import->update_existing ? ['update_existing' => '1'] : []));
    }
}
