<?php

namespace App\Http\Controllers\Forms;

use App\Models\Form;
use App\Support\CurrentWorkspace;

trait Concerns
{
    /** A form in the current workspace. Anything else is a 404. */
    protected function formIn(CurrentWorkspace $current, string|int $id): Form
    {
        return $current->workspace->forms()->whereKey($id)->firstOrFail();
    }
}
