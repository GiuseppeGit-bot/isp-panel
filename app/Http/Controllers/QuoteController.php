<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateQuoteRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\ServicePlan;
use App\Services\Documents\MissingPlaceholderDataException;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\QuoteGenerationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class QuoteController extends Controller
{
    public function index(Customer $customer): View
    {
        return view('quotes.index', [
            'customer' => $customer,
            'documents' => Document::query()->where('customer_id', $customer->id)->where('type', 'quote')
                ->with(['template', 'versions.generatedBy', 'versions.folderItem'])
                ->latest()->get(),
            'templates' => DocumentTemplate::query()->where('is_active', true)->orderBy('name')->get(),
            'servicePlans' => ServicePlan::query()->where('is_active', true)->orderBy('name')->get(),
            'sites' => $customer->sites()->orderBy('name')->get(),
        ]);
    }

    public function store(GenerateQuoteRequest $request, Customer $customer, QuoteGeneratorService $generator): RedirectResponse
    {
        try {
            $version = $generator->generate(new QuoteGenerationRequest(
                DocumentTemplate::query()->findOrFail($request->integer('document_template_id')),
                CustomerSite::query()->findOrFail($request->integer('customer_site_id')),
                ServicePlan::query()->findOrFail($request->integer('service_plan_id')),
                $request->user(),
                $request->filled('setup_price') ? (float) $request->input('setup_price') : null,
                $request->filled('valid_until') ? CarbonImmutable::parse($request->string('valid_until')) : null,
                $request->filled('notes') ? $request->string('notes')->toString() : null,
            ));
        } catch (MissingPlaceholderDataException|InvalidArgumentException $e) {
            return back()->withErrors(['quote' => $e->getMessage()])->withInput();
        }

        return redirect()->route('quotes.index', $customer)
            ->with('status', "Preventivo generato ({$version->document->title}).");
    }
}
