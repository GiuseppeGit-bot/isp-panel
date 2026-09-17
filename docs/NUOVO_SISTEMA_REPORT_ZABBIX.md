# Nuovo sistema di report — solo Zabbix, nessun bot

> Stato: **specifica in fase di raccolta requisiti** — nessun codice scritto. Questo
> documento serve come riferimento/prompt per la fase di progettazione tecnica e
> implementazione, una volta approvato.

## Principio architetturale

Il vecchio sistema (agente Windows installato sui PC, relay, pipeline da Domain
Controller, motore Business Insight) è stato **rimosso completamente**. Il nuovo
sistema si basa su un unico principio:

- **Nessun software installato sui PC clienti.** Il gestionale legge solo dati
  che Zabbix raccoglie nativamente (item standard) o tramite item configurati
  lato Zabbix (non un agente/bot scritto da noi).
- **Unica eccezione**: uno script di logoff GPO che usa `eventcreate.exe`
  (comando nativo di Windows, presente da Vista in poi) per scrivere un evento
  marcatore nel Windows Event Log quando il logoff è forzato da GPO per
  inattività. Non è considerato "un bot" perché è una funzionalità nativa di
  Windows/GPO, e riusa lo stesso canale dati (`eventlog[]`) già letto da
  Zabbix per tutto il resto — nessun secondo meccanismo di raccolta dati.

## Ambito

- **Solo PC** per ora. Server e apparati di rete (switch, access point) restano
  fuori dallo scope attuale, ma la struttura dati/logica va progettata in modo
  da poterli aggiungere in futuro senza riscrivere il sistema.
- **Antivirus/scansione di sicurezza**: rimossa dal nuovo sistema — richiederebbe
  software installato localmente, incompatibile col principio "nessun bot".
- **Aggiornamento del report**: sia automatico (schedulato) sia manuale (su
  richiesta dell'operatore).
- **Flusso di approvazione del report**: resta quello esistente, nessuna
  modifica.

## Tabella principale PC

Colonne:

| Colonna | Contenuto |
|---|---|
| Nome PC | Nome dell'**utente che fa il login più spesso** su quel PC (l'utilizzatore abituale), non l'hostname tecnico |
| Punteggio (1-5) | Punteggio oggettivo calcolato da più fattori (vedi sotto) |
| Aggiornamenti | Stato aggiornamenti Windows |
| Velocità rete | Colore + dettaglio (vedi sotto) |
| Ore acceso e sbloccato | Ore in cui il PC è acceso E non in blocco schermo/sospensione. Schermo bloccato, sospensione e spento **non contano** come "acceso" ai fini di questo conteggio |
| Logout | Colore + dettaglio (vedi sotto) |

### Colonna "Logout"

- Cliccabile: mostra il dettaglio degli orari di logout.
- **Verde** = logout reale, fatto volontariamente dall'utente.
- **Rosso** = logout forzato da GPO per inattività (es. dopo 10 minuti di
  inattività).
- **Problema tecnico**: l'evento Windows generato in entrambi i casi (logoff
  pulito, Event ID 4647/4634) è **identico** — non è possibile distinguere i
  due casi dal solo tipo di evento.
- **Soluzione**: lo script GPO di logoff per inattività scrive, prima di
  effettuare il logoff, un evento marcatore custom nel log eventi tramite
  `eventcreate.exe` (es. `eventcreate /ID 999 /L APPLICATION /T INFORMATION
  /SO "WifireGPO" /D "Logoff forzato per inattivita"`). Zabbix legge questo
  evento tramite lo stesso item `eventlog[]` già usato per il resto. Se il
  marcatore precede un 4647/4634, il logout è "forzato" (rosso); altrimenti è
  "reale" (verde).
- Il conteggio delle "ore acceso" si ferma alla schermata di blocco/logout,
  non oltre.
- **Da verificare con l'utente** (previsto per il 2026-09-17): come è
  configurata oggi concretamente la GPO di logoff a 10 minuti (policy nativa
  "Machine inactivity limit" vs. script/scheduled task custom) — determina
  dove va inserita esattamente la riga `eventcreate`.

### Colonna "Velocità rete"

- Mostra solo un colore, in base alla velocità di collegamento attuale
  (link speed):
  - **Verde** = 1000 Mbps
  - **Giallo** = 100 Mbps
  - **Rosso** = 10 Mbps
- Cliccabile: la spiegazione copre **solo il caso in cui il PC sta andando più
  lento di quanto la sua scheda di rete potrebbe fare** (es. "sta andando a
  100 Mbps ma la scheda di rete supporta 1000 Mbps → probabile problema di
  cavo/switch/porta da controllare"). Se non c'è questo margine (la scheda è
  già al massimo che può dare), non si segnala nessun problema aggiuntivo.
- Deve riconoscere e segnalare esplicitamente se il collegamento è **WiFi**
  (es. "con WiFi") per distinguerlo da un collegamento cablato.
- **Da verificare tecnicamente, non dare per scontato**: se Zabbix nativo
  espone la capacità massima teorica della scheda di rete separata dalla
  velocità attualmente negoziata (necessario per il confronto "sta a 100 ma
  potrebbe fare 1000"). Se questo dato non è disponibile nativamente, va
  trovata un'alternativa senza installare software sui PC.

### Punteggio PC (1-5)

- Calcolato in modo oggettivo da più fattori: aggiornamenti, ore attive,
  logout forzati da GPO, velocità di rete, ecc.
- Fattori esatti e pesi da definire in fase di progettazione tecnica.

## Configurabilità dal gestionale (requisito trasversale)

Tutto ciò che oggi sarebbe "hardcoded" nel codice deve invece essere
**modificabile dal gestionale stesso**, in modo semplice e veloce, senza
intervento sul codice:

- Le **soglie di colore** (es. i valori 1000/100/10 per la velocità di rete)
- I **pesi** di ogni fattore che compone il punteggio PC
- Quali fattori contano nel punteggio e quali no (possibilità di disattivarli)

Questo introduce un modulo nuovo, non presente nel sistema originale: una
schermata di amministrazione "Regole di punteggio" (nome provvisorio), con
validazione per evitare configurazioni inconsistenti (es. soglia rossa
maggiore della soglia verde).

## Aperto / da chiarire prima dell'implementazione

1. Configurazione reale della GPO di logoff a 10 minuti (nativa o custom) —
   il cliente la mostrerà il 2026-09-17.
2. Disponibilità nativa in Zabbix della "capacità massima della scheda di
   rete" separata dalla velocità negoziata attuale.
3. Fattori esatti e pesi di default del punteggio PC (in attesa che l'utente
   finisca di specificare le altre tabelle/sezioni del report).
4. Struttura dati e schermata per la configurabilità di soglie/pesi.
