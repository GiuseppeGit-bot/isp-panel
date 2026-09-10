<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReportMessageTemplate;
use App\Support\ReportMessageDefaults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Testi report" (sezione 8 del piano "Wi-Fire Business Insight",
 * revisione 10/09/2026): ogni frase della Executive Dashboard è
 * modificabile da qui, senza toccare il codice - un root personalizza il
 * tono, corregge una frase, o (in futuro) la traduce, e il prossimo
 * report generato usa subito la nuova versione (vedi ReportTextResolver).
 * Riservato al superutente root (vedi middleware 'root' su queste rotte),
 * stesso criterio di Admin\RolesController - i testi del report sono una
 * leva di comunicazione verso il cliente, non una semplice preferenza.
 */
class ReportMessagesController extends Controller
{
    public function index(): View
    {
        $overrides = ReportMessageTemplate::query()
            ->where('locale', 'it')
            ->get()
            ->keyBy('key');

        // Raggruppate per categoria (la parte prima del primo punto della
        // chiave, es. "scorecard.health.ok.value" -> "scorecard") - lo
        // stesso raggruppamento concettuale del piano (Executive Summary,
        // Scorecard, Azioni consigliate, ecc.), niente da mantenere a
        // parte: la categoria è già dentro il nome della chiave.
        $messages = collect(ReportMessageDefaults::all())
            ->map(function (string $default, string $key) use ($overrides) {
                $override = $overrides->get($key);

                return [
                    'key' => $key,
                    'category' => explode('.', $key)[0],
                    'default' => $default,
                    'content' => $override?->content ?? $default,
                    'is_customized' => $override !== null,
                    'updated_by' => $override?->updatedBy?->name,
                    'updated_at' => $override?->updated_at,
                ];
            })
            ->groupBy('category');

        return view('admin.report-messages.index', ['messages' => $messages]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:2000']]);

        ReportMessageTemplate::query()->updateOrCreate(
            ['key' => $key, 'locale' => 'it'],
            ['content' => $data['content'], 'updated_by' => $request->user()->id],
        );

        return back()->with('status', 'Testo aggiornato.');
    }

    /**
     * Torna al testo "di serie" (ReportMessageDefaults) cancellando la
     * personalizzazione - non richiede riscrivere a mano il default
     * originale per annullare una modifica.
     */
    public function reset(string $key): RedirectResponse
    {
        ReportMessageTemplate::query()->where('key', $key)->where('locale', 'it')->delete();

        return back()->with('status', 'Testo riportato al valore di serie.');
    }

    /**
     * Come reset(), ma per TUTTI i testi in un colpo solo (richiesto
     * esplicitamente: "possiamo tornare ai valori di fabbrica") - utile
     * dopo aver provato diverse personalizzazioni e voler ripartire pulito,
     * senza ripristinare una riga alla volta.
     */
    public function resetAll(): RedirectResponse
    {
        ReportMessageTemplate::query()->where('locale', 'it')->delete();

        return back()->with('status', 'Tutti i testi sono stati riportati ai valori di fabbrica.');
    }
}
