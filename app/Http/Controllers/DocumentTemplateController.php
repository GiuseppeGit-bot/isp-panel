<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentTemplateRequest;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DocumentTemplateController extends Controller
{
    public function index(): View
    {
        return view('document-templates.index', [
            'templates' => DocumentTemplate::query()->orderBy('name')->get(),
            'placeholders' => DocumentPlaceholder::query()->where('is_active', true)->orderBy('category')->orderBy('key')->get()->groupBy(fn (DocumentPlaceholder $p) => $p->category->label()),
        ]);
    }

    public function store(StoreDocumentTemplateRequest $request): RedirectResponse
    {
        DocumentTemplate::create([
            ...$request->safe()->except('is_active'),
            'is_active' => $request->boolean('is_active', true),
            'created_by_id' => $request->user()->id,
            'updated_by_id' => $request->user()->id,
        ]);

        return redirect()->route('document-templates.index')->with('status', 'Template creato.');
    }

    public function update(StoreDocumentTemplateRequest $request, DocumentTemplate $template): RedirectResponse
    {
        $template->update([
            ...$request->safe()->except('is_active'),
            'is_active' => $request->boolean('is_active'),
            'updated_by_id' => $request->user()->id,
        ]);

        return redirect()->route('document-templates.index')->with('status', 'Template aggiornato.');
    }
}
