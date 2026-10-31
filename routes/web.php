<?php

use App\Livewire\SearchForm;
use App\Livewire\SearchResults;
use Illuminate\Support\Facades\Route;

Route::livewire('/', SearchForm::class)->name('search');
Route::livewire('/results', SearchResults::class)->name('results');
