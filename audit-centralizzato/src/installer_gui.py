"""Installer con interfaccia grafica per l'agente Wi-Fire, pensato per essere
UN SOLO eseguibile: chi installa mette "WifireAgentInstaller.exe" sul PC del
cliente, lo lancia con un doppio click, compila due campi e clicca
"Installa" - fine. Nessun altro file da portare, nessun secondo script da
lanciare, nessuna finestra del prompt.

Come funziona in pratica (build-agent.ps1 lo fa già in automatico):
1. WifireAgent.exe (l'agente vero, da agent_runtime.py) viene compilato
   come sempre.
2. QUESTO script viene compilato in un secondo eseguibile, incorporando
   WifireAgent.exe al suo interno come dato allegato (PyInstaller
   --add-data). Il file finale, WifireAgentInstaller.exe, contiene quindi
   sia l'interfaccia grafica sia l'agente vero e proprio in un unico file.
3. All'avvio, l'installer estrae l'agente dal proprio interno e lo copia
   in Program Files - da lì in poi tutto il resto (attività pianificata,
   configurazione protetta e attività mensile) è automatico.

Solo libreria standard di Python (tkinter, ctypes, subprocess): zero
dipendenze aggiuntive da installare nel venv di build.
"""
from __future__ import annotations

import argparse
import ctypes
import hashlib
import json
import os
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import tkinter as tk
import urllib.error
import urllib.request
from pathlib import Path
from tkinter import ttk
from xml.sax import saxutils

try:
    from src.windows_secrets import protect_machine_secret
except ImportError:
    from windows_secrets import protect_machine_secret

TASK_NAME = "Wifire ADMonitor Agent"
INSTALL_DIR = Path(os.environ.get("ProgramFiles", r"C:\Program Files")) / "WifireAgent"
STATE_DIR = Path(os.environ.get("ProgramData", r"C:\ProgramData")) / "WifireAgent"
CREATE_NO_WINDOW = getattr(subprocess, "CREATE_NO_WINDOW", 0)
UPDATE_COPY_BACKOFF_SECONDS = [1, 2, 3, 5, 8]


def is_admin() -> bool:
    try:
        return bool(ctypes.windll.shell32.IsUserAnAdmin())
    except Exception:
        return False


def relaunch_elevated() -> None:
    """Rilancia questo stesso eseguibile con privilegi da amministratore.
    Windows mostra qui la sua finestra di conferma standard (UAC) - la
    stessa che comparirebbe per qualunque installer, non un prompt di
    comandi da usare.
    """
    params = " ".join(f'"{arg}"' for arg in sys.argv[1:])
    ctypes.windll.shell32.ShellExecuteW(None, "runas", sys.executable, params, None, 1)


def bundled_agent_path() -> Path:
    """Percorso di WifireAgent.exe DENTRO il pacchetto - _MEIPASS è la
    cartella temporanea che PyInstaller crea da solo per estrarre i dati
    allegati (--add-data) di un build --onefile.
    """
    base = Path(getattr(sys, "_MEIPASS", Path(__file__).resolve().parent))
    return base / "WifireAgent.exe"


def enroll_machine(api_url: str, enrollment_token: str, hostname: str) -> tuple[bool, str]:
    """Scambia il token "di iscrizione" del cliente (unico, distribuito
    uguale a tutti i PC via GPO) con un vero token di macchina.

    Il gestionale non è mai raggiungibile direttamente da un PC cliente
    (non è mai esposto su internet) - api_url è quindi sempre l'indirizzo
    del proxy relay installato nella rete del cliente, che inoltra la
    richiesta al vero AgentEnrollmentController sul gestionale
    (relay_proxy.py::handle_agent_enroll). Solo libreria standard
    (urllib), stessa scelta di tutto questo file.

    Ritorna (successo, token_o_messaggio_errore).
    """
    payload = json.dumps({"hostname": hostname, "platform": "windows"}).encode("utf-8")
    request = urllib.request.Request(
        api_url.rstrip("/") + "/api/relay/agent/enroll",
        data=payload,
        method="POST",
        headers={
            "Content-Type": "application/json",
            "Accept": "application/json",
            "Authorization": f"Bearer {enrollment_token}",
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            body = json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        detail = exc.read().decode("utf-8", errors="replace")
        return False, f"Auto-registrazione rifiutata ({exc.code}): {detail}"
    except urllib.error.URLError as exc:
        return False, f"Impossibile contattare {api_url}: {exc.reason}"
    except Exception as exc:  # difensivo: mai un crash silenzioso senza spiegazione
        return False, f"Errore durante l'auto-registrazione: {exc}"

    api_token = body.get("api_token")
    if not api_token:
        return False, "Risposta di auto-registrazione senza token."

    return True, api_token


def write_secure_config(api_url: str, api_token: str, hostname: str) -> None:
    STATE_DIR.mkdir(parents=True, exist_ok=True)
    config_path = STATE_DIR / "config.json"
    config_path.write_text(
        json.dumps(
            {
                "api_url": api_url.rstrip("/"),
                "api_token_protected": protect_machine_secret(api_token),
                "machine_id": hostname,
                "hostname": hostname,
                "relay_mode": True,
            },
            indent=2,
        ),
        encoding="utf-8",
    )
    subprocess.run(
        [
            "icacls.exe",
            str(config_path),
            "/inheritance:r",
            "/grant:r",
            "*S-1-5-18:(F)",
            "*S-1-5-32-544:(F)",
        ],
        check=True,
        capture_output=True,
        creationflags=CREATE_NO_WINDOW,
    )


def register_scheduled_task(installed_exe: Path, script_name: str = "monitor.ps1") -> None:
    # --light, non --once: un controllo leggero (chiede solo se e' il
    # momento della scansione pesante - ogni tot ore configurato dal
    # gestionale, o subito su richiesta "manda ora i dati") invece di
    # forzarla ad ogni esecuzione. Ogni minuto invece che una volta al
    # mese: e' il ciclo leggero che deve girare spesso, non quello pesante -
    # vedi run_light_cycle() in agent_runtime.py.
    #
    # --script-name monitor-local.ps1 (Fase 4, "WiFire Agent unificato"):
    # raccoglie SOLO questo PC (CPU/RAM/disco/presenze/sicurezza locali),
    # invece del giro su tutto il dominio via WMI di monitor.ps1 - e' la
    # modalita' pensata per l'installazione su OGNI PC (via GPO), non solo
    # sulla macchina centrale/DC.
    #
    # XML invece del semplice /TR: bug reale scoperto il 9 settembre 2026
    # testando l'auto-registrazione - schtasks.exe /Create senza XML crea
    # un task che permette PIU' istanze in parallelo. Un ciclo che impiega
    # più di un minuto (tipico il giorno della scansione Safety Scanner,
    # anche 20-30 minuti) fa accumulare processi paralleli invece di
    # aspettare che il precedente finisca - visto per davvero: 6 processi
    # WifireAgent.exe bloccati insieme sullo stesso PC. MultipleInstances
    # Policy=IgnoreNew impedisce a una nuova istanza di partire se la
    # precedente non ha ancora finito (silenziosamente saltata, riproverà
    # al minuto successivo). ExecutionTimeLimit come rete di sicurezza in
    # più, nel caso un'istanza si blocchi per davvero (es. script
    # PowerShell in timeout) invece di restare bloccata per sempre.
    args = f"--light --relay --script-name {script_name}"
    task_xml = f"""<?xml version="1.0" encoding="UTF-16"?>
<Task version="1.2" xmlns="http://schemas.microsoft.com/windows/2004/02/mit/task">
  <Triggers>
    <TimeTrigger>
      <Repetition>
        <Interval>PT1M</Interval>
        <StopAtDurationEnd>false</StopAtDurationEnd>
      </Repetition>
      <StartBoundary>2026-01-01T00:00:00</StartBoundary>
      <Enabled>true</Enabled>
    </TimeTrigger>
  </Triggers>
  <Principals>
    <Principal id="Author">
      <UserId>S-1-5-18</UserId>
      <RunLevel>HighestAvailable</RunLevel>
    </Principal>
  </Principals>
  <Settings>
    <MultipleInstancesPolicy>IgnoreNew</MultipleInstancesPolicy>
    <DisallowStartIfOnBatteries>false</DisallowStartIfOnBatteries>
    <StopIfGoingOnBatteries>false</StopIfGoingOnBatteries>
    <AllowHardTerminate>true</AllowHardTerminate>
    <StartWhenAvailable>true</StartWhenAvailable>
    <ExecutionTimeLimit>PT2H</ExecutionTimeLimit>
  </Settings>
  <Actions Context="Author">
    <Exec>
      <Command>{saxutils.escape(str(installed_exe))}</Command>
      <Arguments>{saxutils.escape(args)}</Arguments>
    </Exec>
  </Actions>
</Task>
"""
    with tempfile.NamedTemporaryFile(mode="w", suffix=".xml", encoding="utf-16", delete=False) as handle:
        handle.write(task_xml)
        xml_path = handle.name

    try:
        subprocess.run(
            ["schtasks.exe", "/Create", "/TN", TASK_NAME, "/XML", xml_path, "/F"],
            check=True,
            capture_output=True,
            creationflags=CREATE_NO_WINDOW,
        )
    finally:
        Path(xml_path).unlink(missing_ok=True)

    subprocess.run(
        ["schtasks.exe", "/Run", "/TN", TASK_NAME],
        check=False, capture_output=True, creationflags=CREATE_NO_WINDOW,
    )


def perform_install(
    api_url: str, api_token: str, script_name: str = "monitor.ps1", is_enrollment_token: bool = False,
) -> tuple[bool, str]:
    """Logica di installazione vera e propria, condivisa tra la finestra
    grafica (on_install) e la modalità silenziosa (Fase 4, "WiFire Agent
    unificato" - richiesto esplicitamente: distribuire via GPO su ogni PC
    senza clic manuali, invece che uno per uno). Ritorna (successo, messaggio).

    script_name: "monitor.ps1" (default, macchina centrale/DC - giro su
    tutto il dominio) oppure "monitor-local.ps1" (un PC qualunque -
    raccoglie solo se stesso, Safety Scanner incluso).

    is_enrollment_token: api_token è in realtà il token "di iscrizione" del
    cliente (unico, uguale per tutti i PC, dalla scheda cliente) invece del
    token della singola macchina - viene prima scambiato con un vero token
    di macchina chiamando /api/agent/enroll (auto-registrazione, pensata
    per la distribuzione via GPO su tanti PC senza generare un token a
    mano per ognuno).
    """
    agent_source = bundled_agent_path()
    if not agent_source.exists():
        return False, f"Errore interno: agente non trovato nel pacchetto ({agent_source})."

    hostname = os.environ.get("COMPUTERNAME") or socket.gethostname()

    if is_enrollment_token:
        enrolled, result = enroll_machine(api_url, api_token, hostname)
        if not enrolled:
            return False, result
        api_token = result

    try:
        INSTALL_DIR.mkdir(parents=True, exist_ok=True)
        installed_exe = INSTALL_DIR / "WifireAgent.exe"
        shutil.copyfile(agent_source, installed_exe)

        write_secure_config(api_url, api_token, hostname)

        register_scheduled_task(installed_exe, script_name)

        return True, (
            "Fatto! Un controllo leggero gira ogni minuto (verifica solo se c'è una richiesta in sospeso); "
            "la scansione completa parte da sola secondo l'intervallo configurato dal gestionale, "
            "o subito se richiesta manualmente."
        )
    except subprocess.CalledProcessError as exc:
        detail = exc.stderr.decode("utf-8", errors="replace") if exc.stderr else str(exc)
        return False, f"Errore durante la registrazione dell'attività pianificata: {detail}"
    except Exception as exc:  # difensivo: mai un crash silenzioso senza spiegazione
        return False, f"Errore: {exc}"


def _sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def _script_name_from_existing_task() -> str | None:
    """Rilegge --script-name dall'attività pianificata già registrata
    (monitor.ps1 o monitor-local.ps1), cosi' perform_update() non deve
    saperlo/richiederlo come argomento - eredita semplicemente com'era
    già configurata questa macchina. Nessuna eccezione propagata: un
    'None' (poi risolto a 'monitor.ps1' dal chiamante) è un fallback
    accettabile, mai un motivo per far fallire l'aggiornamento.
    """
    try:
        result = subprocess.run(
            ["schtasks.exe", "/Query", "/TN", TASK_NAME, "/XML"],
            check=True, capture_output=True, creationflags=CREATE_NO_WINDOW,
        )
        xml_text = result.stdout.decode("utf-16", errors="ignore")
        match = re.search(r"--script-name\s+(\S+)", xml_text)
        return match.group(1) if match else None
    except Exception:
        return None


def _end_existing_agent_processes() -> None:
    """Ferma eventuali WifireAgent.exe rimasti attivi prima della copia.

    Best-effort: un update non deve fallire solo perché il task non esiste
    o perché taskkill non trova processi, ma deve comunque provare a
    liberare il file installato prima di sovrascriverlo.
    """
    subprocess.run(
        ["schtasks.exe", "/End", "/TN", TASK_NAME],
        check=False, capture_output=True, creationflags=CREATE_NO_WINDOW,
    )
    subprocess.run(
        ["taskkill.exe", "/IM", "WifireAgent.exe", "/F"],
        check=False, capture_output=True, creationflags=CREATE_NO_WINDOW,
    )


def _copy_agent_with_retry(agent_source: Path, installed_exe: Path) -> tuple[bool, str]:
    last_error = ""

    for attempt, delay in enumerate(UPDATE_COPY_BACKOFF_SECONDS, start=1):
        try:
            shutil.copyfile(agent_source, installed_exe)
            return True, f"Copia agente completata al tentativo {attempt}."
        except OSError as exc:
            last_error = str(exc)
            print(
                f"Tentativo copia agente {attempt}/{len(UPDATE_COPY_BACKOFF_SECONDS)} fallito: {last_error}",
                file=sys.stderr,
            )
            if attempt < len(UPDATE_COPY_BACKOFF_SECONDS):
                time.sleep(delay)

    return False, f"Copia WifireAgent.exe fallita dopo {len(UPDATE_COPY_BACKOFF_SECONDS)} tentativi: {last_error}"


def perform_update() -> tuple[bool, str]:
    """Modalità --update-only (16/09/2026, richiesto esplicitamente dopo
    aver scoperto che wifire-agent-install.ps1 non aggiorna mai i client
    già installati, fermandosi per sempre se config.json esiste già):
    sostituisce SOLO WifireAgent.exe quando è davvero diverso da quello
    incorporato in questo installer, senza mai passare da enroll_machine()
    né da write_secure_config() - un aggiornamento non deve MAI toccare
    token o identità macchina, quelli restano quelli dell'installazione
    originale.

    Separata da perform_install() apposta (non un parametro in più sulla
    stessa funzione): enrollment (una tantum) e aggiornamento binario
    (ripetibile ad ogni riavvio, sempre sicuro da rilanciare) sono due
    operazioni con garanzie diverse - tenerle in due funzioni distinte
    rende impossibile che un futuro cambiamento a una delle due
    trascini per errore anche l'altra.
    """
    config_path = STATE_DIR / "config.json"
    if not config_path.exists():
        return False, (
            f"Nessuna installazione trovata ({config_path} assente): --update-only serve solo per "
            "macchine già registrate. Per una prima installazione usa --silent con "
            "--api-token oppure --enrollment-token."
        )

    agent_source = bundled_agent_path()
    if not agent_source.exists():
        return False, f"Errore interno: agente non trovato nel pacchetto ({agent_source})."

    installed_exe = INSTALL_DIR / "WifireAgent.exe"
    bundled_hash = _sha256(agent_source)

    if installed_exe.exists() and _sha256(installed_exe) == bundled_hash:
        return True, "Agente già aggiornato: nessuna modifica necessaria."

    try:
        INSTALL_DIR.mkdir(parents=True, exist_ok=True)

        # L'attività pianificata gira come SYSTEM ogni minuto - fermare
        # l'istanza eventualmente in corso prima di sovrascrivere l'exe
        # (best-effort: se non sta girando, /End fallisce silenziosamente,
        # non è un errore da bloccare l'aggiornamento per questo).
        _end_existing_agent_processes()

        copied, copy_message = _copy_agent_with_retry(agent_source, installed_exe)
        if not copied:
            return False, copy_message

        installed_hash = _sha256(installed_exe)
        if installed_hash != bundled_hash:
            return False, (
                "Aggiornamento fallito: SHA256 post-copia non coincide "
                f"(installato={installed_hash}, bundled={bundled_hash})."
            )

        # register_scheduled_task() è già idempotente (schtasks /Create /F,
        # vedi commento sopra) - richiamarla qui aggiorna anche il
        # percorso/gli argomenti dell'attività se fossero mai cambiati,
        # senza bisogno di un ramo di codice separato "solo aggiorna task".
        script_name = _script_name_from_existing_task() or "monitor-local.ps1"
        register_scheduled_task(installed_exe, script_name)

        return True, f"Agente aggiornato: nuova versione di WifireAgent.exe installata. {copy_message} Task ricreato con {script_name}."
    except subprocess.CalledProcessError as exc:
        detail = exc.stderr.decode("utf-8", errors="replace") if exc.stderr else str(exc)
        return False, f"Errore durante l'aggiornamento dell'attività pianificata: {detail}"
    except Exception as exc:  # difensivo: mai un crash silenzioso senza spiegazione
        return False, f"Errore durante l'aggiornamento: {exc}"


class InstallerApp:
    def __init__(self, root: tk.Tk) -> None:
        self.root = root
        root.title("Installa Agente Wi-Fire")
        root.resizable(False, False)

        padding = {"padx": 15, "pady": 4}
        hostname = os.environ.get("COMPUTERNAME") or socket.gethostname()

        ttk.Label(
            root, text=f"Nome di questo PC (hostname): {hostname}",
            font=("Segoe UI", 9, "bold"),
        ).grid(row=0, column=0, columnspan=2, sticky="w", padx=15, pady=(15, 10))

        ttk.Label(root, text="Indirizzo pubblico del proxy Wi-Fire (https://...):").grid(
            row=1, column=0, columnspan=2, sticky="w", **padding,
        )
        self.url_var = tk.StringVar()
        ttk.Entry(root, textvariable=self.url_var, width=55).grid(
            row=2, column=0, columnspan=2, sticky="we", padx=15,
        )

        ttk.Label(root, text="Token (macchina o di iscrizione - vedi scheda cliente):").grid(
            row=3, column=0, columnspan=2, sticky="w", **padding,
        )
        self.token_var = tk.StringVar()
        ttk.Entry(root, textvariable=self.token_var, width=55, show="*").grid(
            row=4, column=0, columnspan=2, sticky="we", padx=15,
        )

        # Auto-registrazione (AgentEnrollmentController): un solo token
        # "di iscrizione" per cliente, distribuito uguale a tutti i PC -
        # ogni PC lo scambia da solo con il proprio token di macchina al
        # primo avvio. Spuntato di default: e' il flusso pensato per la
        # distribuzione su tanti PC (via GPO); chi installa a mano una
        # singola macchina con un token già suo lo puo' deselezionare.
        self.is_enrollment_var = tk.BooleanVar(value=True)
        ttk.Checkbutton(
            root, text="È un token di iscrizione (auto-registra questo PC)",
            variable=self.is_enrollment_var,
        ).grid(row=5, column=0, columnspan=2, sticky="w", padx=15, pady=(4, 0))

        # Fase 4/5 (WiFire Agent unificato): la maggior parte dei PC deve
        # raccogliere solo se stessa (Safety Scanner incluso) - il giro su
        # tutto il dominio resta solo per la macchina centrale/DC. "Questo
        # PC" e' la scelta di default: la installazione manuale singola,
        # come questa finestra, e' quasi sempre per un PC normale, non il DC.
        ttk.Label(root, text="Tipo di installazione:").grid(
            row=6, column=0, columnspan=2, sticky="w", padx=15, pady=(4, 0),
        )
        self.script_mode_var = tk.StringVar(value="monitor-local.ps1")
        ttk.Radiobutton(
            root, text="Questo PC (raccoglie solo se stesso, con Safety Scanner)",
            variable=self.script_mode_var, value="monitor-local.ps1",
        ).grid(row=7, column=0, columnspan=2, sticky="w", padx=15)
        ttk.Radiobutton(
            root, text="Macchina centrale/DC (giro su tutto il dominio)",
            variable=self.script_mode_var, value="monitor.ps1",
        ).grid(row=8, column=0, columnspan=2, sticky="w", padx=15)

        self.status_var = tk.StringVar(value="")
        ttk.Label(root, textvariable=self.status_var, foreground="#555", wraplength=380).grid(
            row=9, column=0, columnspan=2, sticky="w", padx=15, pady=(10, 5),
        )

        self.install_button = ttk.Button(root, text="Installa", command=self.on_install)
        self.install_button.grid(row=10, column=0, sticky="w", padx=15, pady=15)

        self._installed = False

    def on_install(self) -> None:
        if self._installed:
            self.root.destroy()
            return

        api_url = self.url_var.get().strip()
        api_token = self.token_var.get().strip()
        if not api_url or not api_token:
            self.status_var.set("Compila entrambi i campi prima di continuare.")
            return

        self.install_button.state(["disabled"])
        self.status_var.set("Installazione in corso...")
        self.root.update_idletasks()

        success, message = perform_install(
            api_url, api_token, self.script_mode_var.get(), self.is_enrollment_var.get(),
        )
        self.status_var.set(message)
        if success:
            self.install_button.configure(text="Chiudi")
            self._installed = True
        self.install_button.state(["!disabled"])


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="Installer Agente Wi-Fire")
    parser.add_argument(
        "--silent", action="store_true",
        help="Nessuna finestra: installa direttamente con --api-url/--api-token. "
             "Pensato per la distribuzione via GPO su ogni PC (Fase 4, WiFire Agent unificato) - "
             "richiede di girare già con privilegi amministrativi (es. un task pianificato SYSTEM).",
    )
    parser.add_argument("--api-url", default="", help="Indirizzo del proxy/gestionale Wi-Fire")
    parser.add_argument("--api-token", default="", help="Token della macchina (scheda 'Agenti' del cliente)")
    parser.add_argument(
        "--enrollment-token", default="",
        help="Token DI ISCRIZIONE del cliente (unico, uguale per tutti i PC, dalla scheda cliente) - "
             "in alternativa a --api-token: questo PC si auto-registra da solo e riceve il proprio "
             "token di macchina. Pensato per la distribuzione via GPO su tanti PC (setup-gpo.ps1).",
    )
    parser.add_argument(
        "--script-name", default="monitor.ps1", choices=["monitor.ps1", "monitor-local.ps1"],
        help="monitor.ps1 (default, macchina centrale/DC) o monitor-local.ps1 "
             "(un PC qualunque, raccoglie solo se stesso - Fase 4/5, WiFire Agent unificato).",
    )
    parser.add_argument(
        "--update-only", action="store_true",
        help="Aggiorna SOLO l'agente (WifireAgent.exe + attività pianificata) di una macchina già "
             "registrata (config.json esistente) - non arruola, non tocca config.json/token. "
             "Alternativo a --silent, mai insieme: un aggiornamento non è una nuova installazione.",
    )
    return parser


def main(argv: list[str] | None = None) -> int:
    if sys.platform != "win32":
        print("Questo installer funziona solo su Windows.", file=sys.stderr)
        return 1

    args = build_parser().parse_args(argv)

    if args.update_only:
        # Modalità separata da --silent apposta (richiesto esplicitamente,
        # 16/09/2026): un aggiornamento non deve MAI poter scivolare nel
        # percorso enrollment/config solo perché qualcuno ha passato anche
        # --api-url/--api-token/--enrollment-token per errore o abitudine.
        if args.silent or args.api_url or args.api_token or args.enrollment_token or args.script_name != "monitor.ps1":
            print(
                "--update-only è alternativo a --silent/--api-url/--api-token/--enrollment-token/--script-name: "
                "un aggiornamento eredita la configurazione già presente, non ne accetta una nuova.",
                file=sys.stderr,
            )
            return 1
        if not is_admin():
            print("--update-only richiede privilegi amministrativi.", file=sys.stderr)
            return 1

        success, message = perform_update()
        print(message)
        return 0 if success else 1

    if args.silent:
        # Nessun UAC/relaunch qui: la modalità silenziosa è pensata per
        # girare già come amministratore (un task pianificato GPO eseguito
        # come SYSTEM, stesso schema già usato per Safety Scanner) - un
        # prompt UAC interattivo non avrebbe nessuno a cliccarlo.
        if not is_admin():
            print("Modalità silenziosa: serve già girare con privilegi amministrativi.", file=sys.stderr)
            return 1
        token = args.api_token or args.enrollment_token
        if not args.api_url or not token:
            print("--silent richiede --api-url e uno tra --api-token/--enrollment-token.", file=sys.stderr)
            return 1
        if args.api_token and args.enrollment_token:
            print("--api-token e --enrollment-token sono alternativi, non usarli insieme.", file=sys.stderr)
            return 1

        success, message = perform_install(
            args.api_url, token, args.script_name, is_enrollment_token=bool(args.enrollment_token),
        )
        print(message)
        return 0 if success else 1

    if not is_admin():
        relaunch_elevated()
        return 0

    root = tk.Tk()
    InstallerApp(root)
    root.mainloop()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
