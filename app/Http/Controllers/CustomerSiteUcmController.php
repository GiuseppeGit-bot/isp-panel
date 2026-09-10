<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCustomerSiteUcmRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\UcmExtension;
use App\Services\UcmApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Configurazione del centralino Grandstream UCM (telefonia) di UNA
 * singola sede, e collegamento interno telefonico -> PC monitorato -
 * stesso principio di CustomerSiteDiagnosticsController per Zabbix/RADIUS,
 * ma su una tabella dedicata (UcmExtension) perché qui serve anche un
 * dato in più (quale PC), non solo credenziali.
 */
class CustomerSiteUcmController extends Controller
{
    public function update(UpdateCustomerSiteUcmRequest $request, Customer $customer, CustomerSite $site): RedirectResponse
    {
        abort_unless($site->customer_id === $customer->id, 404);

        $data = $request->validated();

        // Campo password-like: se lasciato vuoto in modifica, non tocca il
        // valore già salvato - stesso principio del token Zabbix.
        if (blank($data['ucm_password'] ?? null)) {
            unset($data['ucm_password']);
        }

        $site->update($data);

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', "Centralino UCM di «{$site->name}» aggiornato.");
    }

    /**
     * Pagina di collegamento interno -> PC: mostra fianco a fianco gli
     * interni VERI letti dal centralino (UcmApiService::listExtensions,
     * con l'IP del telefono registrato per riconoscere la postazione) e i
     * PC noti del cliente, con la mappatura già salvata pre-selezionata.
     * Nessun collegamento automatico - la persona lo fa una volta,
     * modificabile sempre dopo.
     */
    public function extensions(UcmApiService $ucm, Customer $customer, CustomerSite $site): View
    {
        abort_unless($site->customer_id === $customer->id, 404);

        $liveExtensions = $ucm->listExtensions($site);
        $mapped = $site->ucmExtensions()->get()->keyBy('extension');
        $machines = $customer->machines()->orderBy('hostname')->get();

        return view('customer-sites.ucm-extensions', [
            'customer' => $customer,
            'site' => $site,
            'liveExtensions' => $liveExtensions,
            'mapped' => $mapped,
            'machines' => $machines,
        ]);
    }

    public function updateExtensions(Request $request, Customer $customer, CustomerSite $site): RedirectResponse
    {
        abort_unless($site->customer_id === $customer->id, 404);

        $data = $request->validate([
            'extensions' => ['required', 'array'],
            'extensions.*.employee_name' => ['nullable', 'string', 'max:255'],
            // Scoperto un solo "machines,id" durante l'audit senza filtro
            // per cliente si limitava a esistere nella tabella, non ad
            // appartenere a QUESTO cliente - il menu a tendina in
            // extensions() mostra solo i PC del cliente giusto, ma una
            // richiesta costruita a mano avrebbe potuto collegare un
            // interno a un PC di un altro cliente.
            'extensions.*.machine_id' => [
                'nullable',
                'integer',
                Rule::exists('machines', 'id')->where('customer_id', $customer->id),
            ],
        ]);

        foreach ($data['extensions'] as $extension => $row) {
            // Un interno senza nome dipendente inserito non è ancora una
            // mappatura utile - non salviamo righe vuote solo perché
            // comparse nell'elenco live del centralino.
            if (blank($row['employee_name'] ?? null)) {
                UcmExtension::query()
                    ->where('customer_site_id', $site->id)
                    ->where('extension', $extension)
                    ->delete();

                continue;
            }

            UcmExtension::query()->updateOrCreate(
                ['customer_site_id' => $site->id, 'extension' => $extension],
                ['employee_name' => $row['employee_name'], 'machine_id' => $row['machine_id'] ?? null],
            );
        }

        return redirect()
            ->route('clients.sites.ucm-extensions', [$customer, $site])
            ->with('status', 'Collegamenti interno telefonico -> PC aggiornati.');
    }
}
