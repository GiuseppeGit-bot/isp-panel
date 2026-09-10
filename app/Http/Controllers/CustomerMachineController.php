<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerMachineRequest;
use App\Models\Customer;
use App\Models\Machine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CustomerMachineController extends Controller
{
    public function store(StoreCustomerMachineRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();
        $machine = $customer->machines()->create([
            'machine_id' => $data['machine_id'],
            'hostname' => $data['hostname'] ?: $data['machine_id'],
            'platform' => $data['platform'],
            'status' => 'pending',
            'enabled' => true,
            'configuration' => [
                'poll_interval_seconds' => $data['poll_interval_seconds'],
            ],
        ]);

        return $this->redirectWithToken($customer, $machine, 'Macchina registrata.');
    }

    public function regenerateToken(Customer $customer, Machine $machine): RedirectResponse
    {
        $this->ensureMachineBelongsToCustomer($customer, $machine);
        $machine->update(['enabled' => true, 'revoked_at' => null]);

        return $this->redirectWithToken($customer, $machine, 'Token rigenerato. Il precedente non è più valido.');
    }

    public function revoke(Customer $customer, Machine $machine): RedirectResponse
    {
        $this->ensureMachineBelongsToCustomer($customer, $machine);
        // "Revoca" rimuove la macchina, non solo il suo accesso: i report
        // già ricevuti (machine_reports) vengono cancellati a cascata dal
        // database - non ha senso tenere in giro la scheda di un dispositivo
        // che non deve più esistere (es. registrato per errore).
        $machine->delete();

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Macchina rimossa.');
    }

    /**
     * "Manda ora i dati": l'agente vede il flag al prossimo controllo
     * leggero (entro un minuto, se sta girando --light/--service - vedi
     * Machine::shouldRunFullCheck()) e lancia subito la scansione
     * completa, invece di aspettare il primo del mese.
     */
    public function requestFullCheck(Request $request, Customer $customer, Machine $machine): RedirectResponse
    {
        $this->ensureMachineBelongsToCustomer($customer, $machine);

        // Intervallo facoltativo scelto dal tecnico (es. "dal 1 al 15
        // settembre") - se non lo compila, resta il comportamento di
        // sempre (dal primo del mese corrente ad ora).
        $validated = $request->validate([
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', 'after_or_equal:period_from'],
        ]);
        $from = filled($validated['period_from'] ?? null) ? Carbon::parse($validated['period_from']) : null;
        $to = filled($validated['period_to'] ?? null) ? Carbon::parse($validated['period_to']) : null;

        $machine->requestFullCheck($from, $to);

        $periodMessage = $from && $to
            ? " per il periodo {$from->format('d/m/Y')} - {$to->format('d/m/Y')}"
            : '';

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', "Richiesta inviata: «{$machine->hostname}» farà la scansione completa{$periodMessage} entro un minuto.");
    }

    /**
     * Il tecnico scrive/corregge chi usa davvero questo PC - da quel
     * momento l'agente non lo sovrascrive più da solo (vedi
     * Machine::suggestAssignedUser()). Un campo vuoto torna al
     * suggerimento automatico dell'agente.
     */
    public function updateAssignedUser(Request $request, Customer $customer, Machine $machine): RedirectResponse
    {
        $this->ensureMachineBelongsToCustomer($customer, $machine);
        $validated = $request->validate(['assigned_user' => ['nullable', 'string', 'max:255']]);
        $machine->assignUserManually($validated['assigned_user'] ?? null);

        return redirect()->route('clients.show', $customer)->with('status', 'Utente assegnato aggiornato.');
    }

    /**
     * Stessa richiesta di requestFullCheck(), ma per TUTTE le macchine del
     * cliente in un colpo solo - utile subito dopo un rollout su tanti PC
     * (GPO), invece di cliccare "Manda ora i dati" macchina per macchina.
     * Stesso periodo facoltativo, applicato a tutte allo stesso modo.
     */
    public function requestFullCheckAll(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validate([
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', 'after_or_equal:period_from'],
        ]);
        $from = filled($validated['period_from'] ?? null) ? Carbon::parse($validated['period_from']) : null;
        $to = filled($validated['period_to'] ?? null) ? Carbon::parse($validated['period_to']) : null;

        $count = 0;
        foreach ($customer->machines as $machine) {
            $machine->requestFullCheck($from, $to);
            $count++;
        }

        $periodMessage = $from && $to
            ? " per il periodo {$from->format('d/m/Y')} - {$to->format('d/m/Y')}"
            : '';

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', "Richiesta inviata a {$count} macchine{$periodMessage}: faranno la scansione completa entro un minuto.");
    }

    public function regenerateEnrollmentToken(Customer $customer): RedirectResponse
    {
        $customer->regenerateAgentEnrollmentToken();

        return redirect()
            ->route('clients.show', $customer)
            ->with('status', 'Token di iscrizione generato/rigenerato.');
    }

    private function redirectWithToken(Customer $customer, Machine $machine, string $message): RedirectResponse
    {
        return redirect()
            ->route('clients.show', $customer)
            ->with('status', $message)
            ->with('agent_token', $machine->issueApiToken())
            ->with('agent_machine_id', $machine->machine_id);
    }

    private function ensureMachineBelongsToCustomer(Customer $customer, Machine $machine): void
    {
        abort_unless($machine->customer_id === $customer->id, 404);
    }
}
