<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\User;
use App\Support\BrandingManager;
use App\Support\CustomerFolderManager;
use App\Support\SecurityScanDailySummaryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientsController extends Controller
{
    public function __construct(
        private readonly CustomerFolderManager $folderManager,
        private readonly BrandingManager $branding,
    ) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($validated['q'] ?? ''));

        $customers = Customer::query()
            ->withCount('sites')
            ->with(['sites' => fn ($query) => $query->orderBy('site_type')->orderBy('name')])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function (Builder $query) use ($like): void {
                    $query
                        ->where('name', 'like', $like)
                        ->orWhere('danea_code', 'like', $like)
                        ->orWhere('vat_number', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhereHas('sites', function (Builder $query) use ($like): void {
                            $query
                                ->where('name', 'like', $like)
                                ->orWhere('address', 'like', $like)
                                ->orWhere('city', 'like', $like)
                                ->orWhere('province', 'like', $like);
                        });
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('clients.index', [
            'customers' => $customers,
            'search' => $search,
        ]);
    }

    public function show(Customer $customer): View
    {
        $customer->load([
            'sites' => fn ($query) => $query->orderBy('site_type')->orderBy('name'),
            'sites.assignments' => fn ($query) => $query->orderBy('service_type'),
            'sites.workOrders' => fn ($query) => $query->orderByDesc('scheduled_start'),
            'sites.workOrders.interventionReport',
            'sites.ipAssignments.ipAddress',
            'sites.activeAssetAssignments.asset.profile',
            'auditReports',
            'monitoringReports' => fn ($query) => $query
                ->select([
                    'id', 'customer_id', 'period_start', 'period_end', 'status',
                    'prepared_by', 'approved_by', 'sent_by',
                    'prepared_at', 'approved_at', 'sent_at',
                ])
                ->with(['preparer', 'approver', 'sender'])
                ->latest('period_start')
                ->limit(24),
            'systemAlerts' => fn ($query) => $query
                ->where('title', 'Minaccia rilevata (Safety Scanner)')
                ->latest('detected_at')
                ->limit(50)
                ->with(['machine', 'workOrder']),
            'reportTemplate',
            // Niente orderBy() qui insieme a withCount(): con decine di
            // macchine per cliente (rollout agenti del 9 settembre 2026),
            // MySQL ordinava il risultato della subquery del conteggio e
            // andava in "Out of sort memory" (errore 1038) - si ordina in
            // PHP dopo, sulla collection già caricata, più leggero per il
            // database.
            'machines' => fn ($query) => $query->withCount('reports'),
            // 30 invece di 5: il blocco "Macchine autorizzate" ora
            // raggruppa i report per giorno (richiesto esplicitamente, era
            // "troppo confusionaria" con un link per ogni singolo report -
            // con l'agente che manda dati più volte al giorno, 5 bastavano
            // a malapena per un solo giorno) - la vista fa il
            // raggruppamento, qui serve solo caricare abbastanza storico.
            'machines.reports' => fn ($query) => $query
                ->select(['id', 'customer_id', 'machine_id', 'generated_at'])
                ->latest('generated_at')
                ->limit(30),
        ]);
        $customer->setRelation('machines', $customer->machines->sortBy('hostname')->values());

        return view('clients.show', [
            'customer' => $customer,
            'folderRoot' => $this->folderManager->rootFor($customer),
            'assignableUsers' => User::query()->orderBy('name')->get(['id', 'name']),
            'securityScanDailySummary' => SecurityScanDailySummaryBuilder::build($customer),
        ]);
    }

    public function create(): View
    {
        return view('clients.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Checkbox non selezionate non vengono inviate dal browser: senza
        // questa normalizzazione un modulo audit non si potrebbe mai
        // lasciare disattivato in fase di creazione.
        $data['audit_zabbix_enabled'] = $request->boolean('audit_zabbix_enabled');
        $data['audit_osint_enabled'] = $request->boolean('audit_osint_enabled');
        $data['audit_email_enabled'] = $request->boolean('audit_email_enabled');
        $data['audit_auto_send'] = $request->boolean('audit_auto_send');
        $data['agent_monitoring_enabled'] = $request->boolean('agent_monitoring_enabled');
        $data['presence_tracking_enabled'] = $request->boolean('presence_tracking_enabled');
        $data['security_scan_enabled'] = $request->boolean('security_scan_enabled');

        $customer = Customer::create($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Cliente creato correttamente.');
    }

    public function edit(Customer $customer): View
    {
        return view('clients.edit', [
            'customer' => $customer,
            // Risolto qui (dependency injection), non con un
            // `new BrandingManager()` dentro la vista - trovato durante il
            // collaudo finale della Fase 1, unico punto del Business
            // Insight che bypassava il container.
            'branding' => $this->branding->resolve($customer),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();

        // Stesso motivo di store(): una checkbox deselezionata non arriva
        // nella request, va normalizzata esplicitamente a false.
        $data['audit_zabbix_enabled'] = $request->boolean('audit_zabbix_enabled');
        $data['audit_osint_enabled'] = $request->boolean('audit_osint_enabled');
        $data['audit_email_enabled'] = $request->boolean('audit_email_enabled');
        $data['audit_auto_send'] = $request->boolean('audit_auto_send');
        $data['agent_monitoring_enabled'] = $request->boolean('agent_monitoring_enabled');
        $data['presence_tracking_enabled'] = $request->boolean('presence_tracking_enabled');
        $data['security_scan_enabled'] = $request->boolean('security_scan_enabled');

        // Colori normalizzati con il cancelletto - un campo colore HTML5 lo
        // manda già, ma non ci si affida a quello: BrandingManager accetta
        // comunque entrambe le forme, qui è solo per coerenza nel database.
        foreach (['brand_primary_color', 'brand_secondary_color'] as $colorField) {
            if (filled($data[$colorField] ?? null) && ! str_starts_with($data[$colorField], '#')) {
                $data[$colorField] = '#'.$data[$colorField];
            }
        }

        // "Rimuovi logo" prima di un eventuale nuovo upload nella stessa
        // richiesta - non ha senso cancellare un logo appena caricato.
        if ($request->boolean('remove_brand_logo')) {
            $this->branding->deleteLogo($customer);
            $data['brand_logo_path'] = null;
        }
        unset($data['remove_brand_logo']);

        if ($request->hasFile('brand_logo')) {
            $data['brand_logo_path'] = $this->branding->storeLogo($customer, $request->file('brand_logo'))['path'];
        }
        unset($data['brand_logo']);

        $customer->update($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Cliente aggiornato correttamente.');
    }
}
