<?php

use App\Http\Controllers\PublicFormController;
use Illuminate\Support\Facades\Route;

/*
| Public form pages. These routes are outside the web group on purpose: no
| session, no cookies, no CSRF token and no signed-in user. A signed nonce in
| the page binds each submission to the form, version and request key.
*/
Route::get('/f/{slug}', [PublicFormController::class, 'show'])
    ->where('slug', '[a-z0-9-]{1,80}')
    ->name('public-forms.show');

Route::post('/f/{slug}/responses', [PublicFormController::class, 'submit'])
    ->where('slug', '[a-z0-9-]{1,80}')
    ->middleware('throttle:form-submissions')
    ->name('public-forms.submit');
