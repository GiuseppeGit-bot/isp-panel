{{--
    Presenze per utente: fisso, NON dentro $report->html (stessa idea di
    status-pie-chart/activity-histogram-chart) - con 30 PC su un mese
    intero le sessioni diventano centinaia di righe (verificato con dati
    reali, un report da 30 PC ne genera oltre 800 in tutto), troppe per il
    corpo che il tecnico modifica, prima di Salute PC/Problemi.

    Raggruppata per PERSONA invece che per PC (richiesto esplicitamente:
    "per utente è più comodo") - chi lavora su più PC ha una sola riga con
    dentro tutte le sue sessioni, il PC compare per ogni singola voce nel
    dettaglio invece di essere la chiave principale. Account non umani
    (di sistema, di servizio, creati automaticamente da Windows) sono già
    esclusi a monte - vedi WindowsHostReportRenderer::isServiceOrSystemAccount().

    Una riga riassuntiva per utente sempre visibile (poche colonne
    davvero utili, non tutte quelle disponibili - richiesto esplicitamente,
    era "troppo confusionaria"), il dettaglio dentro un <details> nativo -
    nessun JavaScript, funziona anche in un client di posta. Il dettaglio
    mostra un RIEPILOGO per giorno (primo accesso, ultimo accesso, ore
    lavorate, inattività), non più l'elenco grezzo di ogni sessione - le
    singole sessioni restano comunque disponibili, ma dentro un secondo
    <details> annidato per chi vuole davvero controllarle una per una.
    MAI dentro $report->html apposta: Tiptap non ha uno schema per
    <details> e lo appiattirebbe in testo semplice alla prima modifica del
    report, anche non toccando questa sezione (stesso motivo per cui è già
    stato scartato altrove, vedi il commento su
    WindowsHostReportRenderer::descriptionCell()).

    Giorni sotto un'ora di presenza (rumore) o sopra le 10 ore (quasi
    certamente un logout mancato, non ore lavorate reali) non compaiono
    affatto - un numero palesemente sbagliato in un report che deve
    "controllare se le persone lavorano o no" toglie credibilità a tutto
    il resto (richiesto esplicitamente) - vedi le costanti
    MIN_DAY_MINUTES/MAX_DAY_MINUTES in WindowsHostReportRenderer.
    "Inattività" è REALE (mouse/tastiera davvero fermi, dal trigger Zabbix
    "Inattività prolungata" su wifire.idle.seconds - vedi
    ZabbixApiService::findIdleIntervalsForGroup()) quando Zabbix è
    configurato per quel PC; altrimenti è una STIMA - la parte della
    giornata (dal primo accesso all'ultimo) NON coperta da nessuna sessione
    attiva (blocco schermo, pausa, disconnessione: qualunque "buco" conta,
    il registro Security non li distingue tra loro). Il dato reale
    SOSTITUISCE la stima quando disponibile (richiesto esplicitamente) - un
    piccolo "(stimata)" segnala quando si sta ancora usando la stima, per
    non far credere che sia lo stesso dato preciso. Colorata (verde/giallo/
    rosso) per leggerla a colpo d'occhio - richiesto esplicitamente.

    @param list<array{user:string, first:string, last:string, total_hours:string, daily_average:string, inactivity:string, inactivity_tier:string, quality_label:string, quality_tier:string, days:list<array{date:string, date_label:string, first_login:string, last_logout:string, worked:string, inactivity:string, inactivity_tier:string, inactivity_source:string}>, entries:list<array{pc:string, start:string, end:string, duration:string, quality:string}>}> $presence
--}}
@if (! empty($presence))
    <h2>Attività utenti</h2>
    <table id="digital-activity-users" class="presence-table v2-presence-table v2-semantic-table v2-reveal">
        <thead>
            <tr>
                <th data-insight-key="presence_user" data-insight-value="Utente">Utente</th>
                <th data-insight-key="total_hours" data-insight-value="Ore totali lavorate">Ore totali lavorate</th>
                <th data-insight-key="daily_average" data-insight-value="Media/giorno">Media/giorno</th>
                <th data-tutorial-label="Tempo senza attività rilevata" data-insight-key="inactivity" data-insight-value="Tempo senza attività rilevata">Tempo senza attività rilevata</th>
                <th data-insight-key="quality" data-insight-value="Qualità">Qualità</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($presence as $user)
                <tr @class(['alt-row' => $loop->even])>
                    <td class="presence-user-name" data-insight-key="presence_user" data-insight-value="{{ $user['user'] }}">{{ $user['user'] }}</td>
                    <td data-insight-key="total_hours" data-insight-value="{{ $user['total_hours'] }}">{{ $user['total_hours'] }}</td>
                    <td data-insight-key="daily_average" data-insight-value="{{ $user['daily_average'] }}">{{ $user['daily_average'] }}</td>
                    {{-- ?? 'N/D'/'nd': report già salvati prima di questa
                         modifica non hanno questi campi nel JSON - senza il
                         fallback, la pagina va in errore 500 finché il
                         report non si ricalcola da solo. --}}
                    <td class="metric-{{ $user['inactivity_tier'] ?? 'nd' }}" data-tutorial-label="Tempo senza attività rilevata" data-insight-key="inactivity" data-insight-value="{{ $user['inactivity'] ?? 'N/D' }}" data-insight-severity="{{ $user['inactivity_tier'] ?? 'nd' }}">{{ $user['inactivity'] ?? 'N/D' }}</td>
                    <td class="metric-{{ $user['quality_tier'] }}" data-insight-key="quality" data-insight-value="{{ $user['quality_label'] }}" data-insight-severity="{{ $user['quality_tier'] }}">{{ $user['quality_label'] }}</td>
                </tr>
                @if (! empty($user['days']))
                    <tr class="presence-detail-row">
                        <td colspan="5">
                            <details class="v2-user-modal" data-user="{{ $user['user'] }}">
                                <summary class="v2-detail-trigger"><span aria-hidden="true">⌄</span> Apri dettagli</summary>
                                <button type="button" class="no-print v2-modal-close" onclick="closeUserDetail(this)" aria-label="Chiudi dettaglio">×</button>
                                <button type="button" class="no-print pc-print-button" onclick="printPresencePc(this)">Stampa questo utente</button>
                                <table>
                                    <thead>
                                        <tr>
                                            <th data-insight-key="session_day" data-insight-value="Giorno">Giorno</th>
                                            <th data-insight-key="session_access" data-insight-value="Primo accesso">Primo accesso</th>
                                            <th data-insight-key="session_access" data-insight-value="Ultimo accesso">Ultimo accesso</th>
                                            <th data-insight-key="total_hours" data-insight-value="Ore lavorate">Ore lavorate</th>
                                            <th data-insight-key="inactivity" data-insight-value="Inattività">Inattività</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($user['days'] as $day)
                                            <tr>
                                                <td>{{ $day['date_label'] }}</td>
                                                <td>{{ $day['first_login'] }}</td>
                                                <td>{{ $day['last_logout'] }}</td>
                                                <td data-insight-key="total_hours" data-insight-value="{{ $day['worked'] }}">{{ $day['worked'] }}</td>
                                                <td class="metric-{{ $day['inactivity_tier'] ?? 'nd' }}" data-insight-key="inactivity" data-insight-value="{{ $day['inactivity'] }}" data-insight-severity="{{ $day['inactivity_tier'] ?? 'nd' }}">
                                                    {{ $day['inactivity'] }}
                                                    {{-- 'estimated' = Zabbix non configurato per questo PC, il
                                                         numero è una stima dai buchi tra sessioni - va detto in
                                                         chiaro, non farlo passare per lo stesso dato preciso
                                                         di 'zabbix' (mouse/tastiera davvero fermi). --}}
                                                    @if (($day['inactivity_source'] ?? 'estimated') === 'estimated')
                                                        <br><small>(stimata)</small>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                {{-- Le singole sessioni restano disponibili
                                     per chi vuole davvero controllarle una
                                     per una, ma chiuse di default - non più
                                     la vista principale (era il motivo
                                     della confusione: decine di righe quasi
                                     identiche invece di un riepilogo). --}}
                                @if (! empty($user['entries']))
                                    <details>
                                        <summary class="v2-detail-trigger"><span aria-hidden="true">⌄</span> Apri sessioni</summary>
                                        @php
                                            $groupedByDay = collect($user['entries'])->groupBy(
                                                fn (array $entry) => $entry['start'] !== '-' ? substr($entry['start'], 0, 10) : 'Data sconosciuta'
                                            );
                                        @endphp
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th data-insight-key="session_pc" data-insight-value="PC">PC</th>
                                                    <th data-insight-key="session_access" data-insight-value="Inizio">Inizio</th>
                                                    <th data-insight-key="session_access" data-insight-value="Fine">Fine</th>
                                                    <th data-insight-key="session_duration" data-insight-value="Durata">Durata</th>
                                                    <th data-insight-key="quality" data-insight-value="Qualità">Qualità</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($groupedByDay as $day => $dayEntries)
                                                    <tr class="presence-day-row">
                                                        <td colspan="5">
                                                            {{ $day === 'Data sconosciuta' ? $day : \Illuminate\Support\Carbon::createFromFormat('d/m/Y', $day)->translatedFormat('l j F Y') }}
                                                        </td>
                                                    </tr>
                                                    @foreach ($dayEntries as $entry)
                                                        <tr>
                                                            <td>{{ $entry['pc'] }}</td>
                                                            <td>{{ $entry['start'] !== '-' ? substr($entry['start'], 11) : '-' }}</td>
                                                            <td>{{ $entry['end'] !== '-' ? substr($entry['end'], -5) : '-' }}</td>
                                                            <td data-insight-key="session_duration" data-insight-value="{{ $entry['duration'] }}">{{ $entry['duration'] }}</td>
                                                            <td @class(['metric-ok' => $entry['quality'] === 'Completa', 'metric-critical' => $entry['quality'] === 'Incompleta']) data-insight-key="quality" data-insight-value="{{ $entry['quality'] }}">{{ $entry['quality'] }}</td>
                                                        </tr>
                                                    @endforeach
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </details>
                                @endif
                            </details>
                        </td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
    <p class="v2-data-note">{{ ($text ?? null)?->resolve('disclaimer.activity') }}</p>
@endif
