# Business Insight V1.1 — Architettura implementata

## Scopo del documento

Questo documento fotografa l'architettura effettivamente implementata per il Business Insight nella versione 1.1.

Non descrive un'architettura futura o un piano di refactoring: rappresenta il comportamento attuale del progetto dopo la migrazione del documento verso il Repository Documentale.

## Decisioni architetturali (ADR)

### ADR-001 — Il Repository è la Single Source of Truth

Il documento ufficiale viene conservato nel Repository Documentale perché il filesystem organizzato per cliente rappresenta il fascicolo aziendale e deve contenere una sola copia autorevole del documento.

Questa scelta evita divergenze tra una copia nel database e una copia nelle Cartelle, rende il documento direttamente scaricabile e permette di sostituire il file dello stesso periodo senza introdurre duplicati.

### ADR-002 — Il database non è un archivio documentale

Il database conserva dati strutturati: stato, workflow, indicatori, metadati e riferimenti operativi. Non conserva più nuove copie persistenti del documento HTML.

Questa separazione mantiene efficienti le query delle dashboard, evita di usare colonne testuali come storage documentale e consente di cambiare il backend di archiviazione senza riscrivere la logica analitica.

### ADR-003 — Renderer e Repository sono separati

`BusinessInsightDocumentRenderer` compone il documento; `BusinessInsightArchiver` lo salva e lo legge. Il Renderer non conosce il filesystem e l'Archiver non decide come comporre il contenuto.

La separazione riduce l'accoppiamento, rende i componenti testabili singolarmente e prepara l'evoluzione verso storage differenti.

### ADR-004 — Il workflow resta nel database

Bozza, preparazione, approvazione, invio e relative autorizzazioni sono stati del processo gestionale, non proprietà del file fisico.

Il database è quindi il posto corretto per garantire transizioni atomiche, permessi, audit operativo e interrogazioni delle dashboard.

### ADR-005 — Il Repository non gestisce il workflow

Il Repository gestisce cartelle, identità fisica, contenuto e sostituzione del documento. Non decide se un report è approvato, inviato o modificabile.

Questa decisione impedisce di confondere la disponibilità di un file con lo stato autorizzativo del processo.

### ADR-006 — Migrazione progressiva e compatibilità

La migrazione è stata eseguita per passi: prima lettura dal Repository, poi scrittura dei nuovi documenti nel Repository, infine mantenimento del fallback per i dati storici.

Il fallback riduce il rischio operativo e permette di migrare i report precedenti senza interrompere il gestionale.

## Principi progettuali

- **Single Source of Truth** — un documento ufficiale, una sola posizione autorevole.
- **Separation of Concerns** — composizione, storage, workflow e analisi hanno responsabilità distinte.
- **Single Responsibility** — ogni componente svolge una responsabilità principale e non invade quelle degli altri.
- **Repository Pattern** — il dominio utilizza un'astrazione documentale e non dipende dai percorsi fisici.
- **Progressive Refactoring** — ogni migrazione deve essere piccola, verificabile e reversibile.
- **Backward Compatibility** — i dati storici restano leggibili durante la transizione.
- **Incremental Evolution** — le astrazioni future devono essere introdotte quando esistono casi d'uso reali da validare.
- **Structured Data First** — dashboard e analisi usano indicatori strutturati, non effettuano scraping dell'HTML.

## Responsabilità dei componenti

| Componente | Responsabilità | Non deve fare |
|---|---|---|
| `MonitoringReport` | Conservare workflow, stato, indicatori, metadati e sorgenti del report | Essere il repository ufficiale del documento HTML |
| `UpdateMonthlyMonitoringReport` | Calcolare indicatori, raccogliere sorgenti e avviare la pubblicazione del documento | Gestire direttamente percorsi o filesystem |
| `BusinessInsightDocumentRenderer` | Comporre HTML, dashboard, sintesi e branding | Accedere direttamente al filesystem o gestire autorizzazioni |
| `BusinessInsightArchiver` | Salvare, sostituire e leggere il documento nel Repository | Calcolare KPI o decidere lo stato del workflow |
| `CustomerFolderManager` | Gestire struttura cartelle, nomi, conflitti e record documentali | Generare il contenuto del Business Insight |
| `CustomerDriveDisk` | Astrarre il disco fisico e le operazioni sui contenuti | Conoscere il workflow o la semantica del report |
| Workflow controller/action | Gestire transizioni, permessi e date del processo | Modificare il contenuto HTML del documento |
| Dashboard | Leggere indicatori e metadati dal database | Leggere o interpretare l'HTML archiviato |
| API | Esporre dati e riferimenti secondo il contratto applicativo | Creare una seconda copia permanente del documento |

## Diagramma architetturale

### Percorso del documento

```text
Sorgenti Windows / Zabbix / Audit
                │
                ▼
Business Logic di generazione
                │
                ▼
BusinessInsightDocumentRenderer
                │  HTML completo
                ▼
BusinessInsightArchiver
                │
                ▼
CustomerFolderManager + CustomerDriveDisk
                │
                ▼
Repository Documentale / Filesystem
                │
                ▼
Utente: apertura, download, stampa, ZIP email
```

### Percorso dei metadati e del workflow

```text
Business Logic
      │
      ▼
MonitoringReport
      │
      ├── Workflow e permessi
      ├── Indicatori e KPI
      ├── Metadati e sorgenti
      │
      ├── Dashboard
      └── API
```

I due percorsi sono collegati dal riferimento operativo al documento, ma non duplicano il contenuto HTML nel database.

## Vincoli architetturali

Le seguenti regole sono vincolanti per gli sviluppi futuri:

1. Il documento ufficiale non deve essere letto dal database quando esiste nel Repository.
2. Il Repository è l'unica sorgente ufficiale del documento Business Insight.
3. Le Dashboard devono usare esclusivamente indicatori e metadati strutturati.
4. Il Renderer non deve accedere direttamente al filesystem.
5. Il Repository non deve decidere stati, permessi o transizioni del workflow.
6. Il Workflow non deve modificare direttamente il contenuto HTML.
7. Il database non deve tornare a essere un archivio documentale.
8. Ogni sostituzione dello stesso cliente e periodo deve evitare copie duplicate.
9. Lo ZIP deve essere trattato come formato di distribuzione, non come documento ufficiale.
10. Ogni modifica architetturale deve mantenere un fallback o una migrazione esplicita per i dati storici coinvolti.

## Principio architetturale

Il Business Insight è un documento HTML generato dal gestionale e archiviato nel fascicolo documentale del cliente.

La responsabilità delle informazioni è separata:

- **Repository Documentale**: contiene il documento HTML ufficiale.
- **Database**: contiene stato, workflow, metadati, indicatori e riferimenti necessari alla gestione.
- **Dashboard**: utilizzano esclusivamente gli indicatori e i metadati del database; non leggono l'HTML.

Per i nuovi documenti e per quelli rigenerati, il Repository Documentale è la Single Source of Truth del contenuto.

## Struttura del documento nel Repository

Ogni Business Insight viene archiviato nella cartella del cliente secondo questa struttura:

```text
Report/
└── Business Insight/
    └── {anno}/
        └── BusinessInsight-{anno}-{mese}.html
```

Per lo stesso cliente e periodo, una nuova archiviazione sostituisce il file precedente invece di creare una copia duplicata.

Il nome logico del documento è indipendente dal nome fisico del file sul disco: il Repository mantiene un riferimento al file tramite `CustomerFolderItem` e `disk_filename`.

## Componenti principali

### `MonitoringReport`

Rappresenta il record operativo del report e mantiene:

- cliente e periodo;
- stato del workflow;
- utenti e date di preparazione, approvazione e invio;
- indicatori e riepiloghi per dashboard e pagina gestionale;
- sorgenti utilizzate per generare il documento;
- errori di invio o archiviazione;
- riferimenti tecnici necessari alla compatibilità storica.

Il modello non è più la destinazione ufficiale del documento HTML per i nuovi flussi.

### `BusinessInsightDocumentRenderer`

È il punto centralizzato di composizione del documento completo. Coordina:

- dashboard direzionale;
- sintesi esecutiva;
- branding del cliente;
- contenuto tecnico generato;
- vista HTML di stampa.

Il renderer può ricevere il contenuto tecnico generato e produrre l'HTML completo destinato al Repository.

### `BusinessInsightArchiver`

Gestisce il ciclo documentale nel Repository:

- calcola la cartella di destinazione;
- crea o aggiorna il documento del periodo;
- individua il documento archiviato;
- legge l'HTML ufficiale dal Repository;
- costruisce lo ZIP temporaneo per la distribuzione email.

### `CustomerFolderManager` e `CustomerDriveDisk`

Separano il dominio dal filesystem concreto:

- `CustomerFolderManager` gestisce cartelle, nomi, conflitti e record documentali;
- `CustomerDriveDisk` gestisce il contenuto fisico sul disco configurato.

Il dominio non deve conoscere direttamente i percorsi fisici del filesystem.

## Flusso di generazione

1. Una sorgente Windows, Zabbix o Audit aggiorna il report mensile.
2. `UpdateMonthlyMonitoringReport` calcola il contenuto tecnico e gli indicatori.
3. Le sorgenti utilizzate vengono registrate in `source_data`.
4. Il contenuto tecnico viene passato a `BusinessInsightDocumentRenderer`.
5. Il renderer produce il documento HTML completo, comprensivo di branding, dashboard e sintesi.
6. `BusinessInsightArchiver` salva il documento nel Repository Documentale.
7. Il database viene aggiornato solo con indicatori, stato, metadati e riferimenti operativi.

La generazione non utilizza più `MonitoringReport->html` come destinazione persistente.

## Ruolo del Repository Documentale

Il Repository è il punto ufficiale per:

- anteprima del documento già pubblicato;
- apertura del documento archiviato;
- stampa e salvataggio locale in PDF tramite browser;
- download;
- distribuzione del documento;
- sostituzione della versione precedente dello stesso periodo.

Quando il file archiviato esiste, la pagina gestionale e l'anteprima lo leggono direttamente dal Repository.

## Ruolo del database

Il database non viene utilizzato come archivio documentale per i nuovi flussi.

Conserva invece:

- workflow e stato del report;
- periodo e cliente;
- indicatori PC, sicurezza, attività e presenza;
- riepiloghi degli apparati di rete;
- sorgenti utilizzate per la generazione;
- date e utenti del workflow;
- errori di invio e archiviazione;
- informazioni necessarie alle dashboard e alle API.

Le dashboard continuano a leggere esclusivamente questi dati strutturati.

## Workflow del documento

Il workflow applicativo resta invariato:

```text
Bozza → Preparato → Approvato → Invio in corso → Inviato
```

Il Repository non sostituisce il workflow. Il workflow continua a essere gestito dal database, mentre il Repository conserva il documento prodotto dal workflow.

L'archiviazione non modifica autonomamente le autorizzazioni o gli stati del report.

## Rigenerazione

La rigenerazione:

1. individua le sorgenti più recenti del periodo;
2. ricostruisce il contenuto tecnico da zero;
3. ricalcola indicatori e riepiloghi;
4. resetta lo stato operativo secondo il comportamento già previsto dal gestionale;
5. genera il documento HTML completo;
6. sostituisce nel Repository il documento dello stesso cliente e periodo.

Non vengono create copie permanenti aggiuntive dello stesso Business Insight.

## Invio email

Durante l'invio:

1. il renderer produce il documento completo;
2. il documento viene archiviato nel Repository;
3. il sistema rilegge il documento ufficiale dal Repository;
4. il contenuto riletto viene inserito in uno ZIP;
5. lo ZIP viene allegato all'email;
6. il workflow viene portato allo stato `sent` se l'invio riesce.

Lo ZIP è un contenitore temporaneo di distribuzione e non rappresenta una seconda fonte documentale. Il documento ufficiale resta l'HTML archiviato nel Repository.

Se l'archiviazione fallisce prima dell'invio, il sistema mantiene un fallback al documento appena generato, registra l'errore in `archive_error` e non trasforma automaticamente il problema di archiviazione in un errore di invio.

## Compatibilità con i report storici

I report precedenti alla migrazione potrebbero non avere un documento nel Repository.

Per questi casi:

- la pagina del report utilizza il documento archiviato quando disponibile;
- in assenza del documento archiviato, utilizza temporaneamente `MonitoringReport->html`;
- l'anteprima mantiene lo stesso fallback;
- il comportamento visibile all'utente resta compatibile.

Il fallback è quindi una misura transitoria per la retrocompatibilità e non una destinazione per i nuovi documenti.

## Presenza residua di `MonitoringReport->html`

La colonna è ancora presente perché:

- contiene il contenuto di report storici non ancora migrati;
- consente di visualizzare quei report se il file del Repository non esiste;
- alcuni test e dati legacy la utilizzano per simulare lo stato precedente alla migrazione.

Nei flussi applicativi attuali non vengono più effettuate nuove scritture persistenti verso `MonitoringReport->html`.

Le letture residue sono limitate al fallback di compatibilità nella visualizzazione e nella stampa dei report privi di documento archiviato.

## Condizioni per rimuovere definitivamente la colonna `html`

La colonna potrà essere eliminata solo dopo aver verificato tutti i seguenti punti:

1. ogni report storico necessario è stato archiviato nel Repository;
2. nessun controller, action, job, comando, API o vista legge più `MonitoringReport->html`;
3. non esistono più fallback applicativi verso il campo;
4. i test sono stati migrati per verificare il Repository;
5. eventuali esportazioni o integrazioni esterne non dipendono dalla colonna;
6. è disponibile una procedura di backup e rollback della migrazione;
7. una migrazione database separata ha rimosso il campo solo dopo una verifica finale dei riferimenti.

La rimozione non deve essere eseguita automaticamente come parte di questo sprint.

## Evoluzione futura

Questa architettura rappresenta la Versione 1.1 del Business Insight e costituisce la base per il futuro Document Engine della piattaforma.

Il Document Engine non viene introdotto in questa versione. V1.1 consolida soltanto i confini necessari oggi:

- identità e riferimento del documento;
- Repository astratto rispetto al filesystem;
- renderer separato dallo storage;
- database come indice operativo;
- workflow separato dal contenuto.

Quando esisteranno ulteriori tipologie documentali reali, come Preventivi, Contratti, Manuali, Verbali o Certificazioni, sarà possibile generalizzare questi confini in un Document Engine comune.

Eventuali funzionalità più avanzate — versioni documentali, rappresentazioni multiple, policy, audit documentale ed eventi di dominio — dovranno essere introdotte solo dopo la validazione di casi d'uso concreti e non fanno parte della V1.1.

## Stato architetturale V1.1

Business Insight V1.1 è ora implementato con questa separazione:

```text
Sorgenti e indicatori
        ↓
MonitoringReport (workflow e indice)
        ↓
BusinessInsightDocumentRenderer
        ↓
BusinessInsightArchiver
        ↓
Repository Documentale (HTML ufficiale)
```

Il sistema è pronto per l'evoluzione del futuro Document Engine. La sola attività residua della migrazione V1.1 è la gestione dei report storici e, una volta completata, la rimozione definitiva della colonna legacy `html`.
