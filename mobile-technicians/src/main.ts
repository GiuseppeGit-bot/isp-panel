import { Camera, CameraDirection, CameraResultType, CameraSource, type CameraPhoto } from '@capacitor/camera';
import { BackgroundGeolocation } from '@gachlab/capacitor-background-geolocation';
import './styles.css';

type Material = { id: number; name: string; quantity?: string; required: boolean; checked: boolean };
type WorkOrder = { id: number; code: string; title: string; field_status: string; materials: Material[] };
const api = 'http://192.168.100.159/api/technician';
const workflow = [['Presa in carico', 'taken_over'], ['Preparazione e controllo materiali', 'materials'], ['Impostazione destinazione', 'destination_set'], ['Partenza', 'departed'], ['Arrivo dal cliente', 'arrived'], ['Foto cantiere', 'site_photo'], ['Conferma eseguibilità', 'operable'], ['Avvio lavorazione', 'started'], ['Foto avanzamento', 'progress_photo'], ['Pausa / ripresa', 'paused'], ['Test fisici', 'physical_test'], ['Test funzionali', 'functional_test'], ['Foto dei test', 'test_photo'], ['Firma cliente', 'customer_signature'], ['Chiusura definitiva / continua W.O.', 'completed']] as const;
const states = ['assigned', 'checked_in', 'taken_over', 'destination_set', 'departed', 'arrived', 'operable', 'working', 'paused', 'completed'];
let token = sessionStorage.getItem('wifire_mobile_token') ?? '';
let workOrder: WorkOrder | null = null;
let signed = false;
let presencePhoto: CameraPhoto | null = null;
let gpsActive = false;

const get = <T extends Element>(selector: string): T => { const element = document.querySelector<T>(selector); if (!element) throw new Error(`Elemento mancante: ${selector}`); return element; };
const canvas = get<HTMLCanvasElement>('#signature');
const canvasContext = canvas.getContext('2d');
if (!canvasContext) throw new Error('Firma non supportata.');
const context: CanvasRenderingContext2D = canvasContext;
const checkIn = get<HTMLButtonElement>('#check-in');

function headers(): HeadersInit { return { Accept: 'application/json', Authorization: `Bearer ${token}` }; }
function position(): number { return workOrder === null ? -1 : states.indexOf(workOrder.field_status); }
function resizeCanvas(): void { const ratio = devicePixelRatio || 1; const box = canvas.getBoundingClientRect(); canvas.width = box.width * ratio; canvas.height = box.height * ratio; context.setTransform(ratio, 0, 0, ratio, 0, 0); context.lineWidth = 2.5; context.lineCap = 'round'; context.lineJoin = 'round'; }
function syncCheckIn(): void { checkIn.disabled = !(signed && presencePhoto && gpsActive && workOrder); }
function activateWorkflow(): void { get('#login-card').setAttribute('hidden', ''); get('#check-in-card').removeAttribute('hidden'); get('#workflow').removeAttribute('hidden'); }
function render(): void {
  if (!workOrder) { return; }
  const order = workOrder;
  get('#work-order-code').textContent = order.code;
  get('#work-order-title').textContent = order.title;
  get('#workflow').innerHTML = workflow.map(([label, event], index) => {
    const enabled = event === 'materials' || event === 'destination_set' ? position() >= 2 : index <= position() - 1;
    if (event === 'materials') { return `<article class="step"><h3>${index + 1}. ${label}</h3><p>Il controllo è registrato e non blocca la partenza.</p>${order.materials.map(material => `<label><input class="material" data-material-id="${material.id}" type="checkbox" ${material.checked ? 'checked' : ''} ${enabled ? '' : 'disabled'}> ${material.name}${material.quantity ? ` · ${material.quantity}` : ''}</label>`).join('')}<button data-event="materials" ${enabled ? '' : 'disabled'}>Registra controllo materiali</button></article>`; }
    const title = event === 'paused' && order.field_status === 'paused' ? 'Riprendi lavorazione' : event === 'completed' ? 'Chiudi definitivamente' : `Registra ${label.toLowerCase()}`;
    return `<article class="step"><h3>${index + 1}. ${label}</h3>${event === 'operable' ? '<p>Se non eseguibile, riprogramma senza avviare la lavorazione.</p>' : ''}<button data-event="${event}" ${enabled ? '' : 'disabled'}>${title}</button>${event === 'operable' ? `<button class="secondary" data-event="not_operable" ${enabled ? '' : 'disabled'}>Non eseguibile · riprogramma</button>` : ''}</article>`;
  }).join('');
}
async function request(path: string, options: RequestInit = {}): Promise<Response> { return fetch(`${api}${path}`, { ...options, headers: { ...headers(), ...options.headers } }); }
async function loadAssignedWorkOrder(): Promise<void> {
  const response = await request('/work-orders');
  if (!response.ok) { throw new Error('Impossibile caricare i work order.'); }
  const payload = await response.json() as { data: WorkOrder[] };
  workOrder = payload.data.find(order => !['completed', 'rescheduled'].includes(order.field_status)) ?? payload.data[0] ?? null;
  if (!workOrder) { get('#connection').textContent = 'Nessun work order assegnato.'; return; }
  activateWorkflow(); render(); syncCheckIn();
}
async function capturePhoto(front = false): Promise<CameraPhoto | null> { try { return await Camera.getPhoto({ quality: 70, resultType: CameraResultType.Uri, source: CameraSource.Camera, direction: front ? CameraDirection.Front : CameraDirection.Rear }); } catch { return null; } }
async function sendEvent(type: string, payload: Record<string, unknown> = {}): Promise<number | null> {
  if (!workOrder) return null;
  const response = await request(`/work-orders/${workOrder.id}/events`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ type, payload, occurred_at: new Date().toISOString() }) });
  if (!response.ok) { get('#connection').textContent = 'Azione non registrata: verifica la connessione VPN e lo stato del work order.'; return null; }
  const data = await response.json() as { data: { id: number; field_status: string } };
  workOrder.field_status = data.data.field_status;
  return data.data.id;
}
async function uploadPhoto(photo: CameraPhoto, eventId: number): Promise<void> {
  if (!workOrder || !photo.webPath) return;
  const blob = await (await fetch(photo.webPath)).blob();
  const formData = new FormData(); formData.append('event_id', String(eventId)); formData.append('photo', blob, `foto-${eventId}.jpg`);
  const response = await request(`/work-orders/${workOrder.id}/attachments`, { method: 'POST', body: formData });
  if (!response.ok) get('#connection').textContent = 'Evento registrato, ma foto non caricata: riprova con la VPN attiva.';
}
async function sendPhotoEvent(type: string): Promise<void> { const photo = await capturePhoto(); if (!photo) return; const eventId = await sendEvent(type); if (eventId !== null) await uploadPhoto(photo, eventId); render(); }

canvas.addEventListener('pointerdown', event => { const box = canvas.getBoundingClientRect(); canvas.setPointerCapture(event.pointerId); context.beginPath(); context.moveTo(event.clientX - box.left, event.clientY - box.top); signed = true; syncCheckIn(); });
canvas.addEventListener('pointermove', event => { if (!signed) return; const box = canvas.getBoundingClientRect(); context.lineTo(event.clientX - box.left, event.clientY - box.top); context.stroke(); });
get('#clear-signature').addEventListener('click', () => { context.clearRect(0, 0, canvas.width, canvas.height); signed = false; syncCheckIn(); });
get('#take-presence-photo').addEventListener('click', async () => { presencePhoto = await capturePhoto(true); get('#photo-state').textContent = presencePhoto ? 'Foto di presenza acquisita' : 'Foto annullata'; syncCheckIn(); });
get('#start-location').addEventListener('click', async () => { try { const tracker = BackgroundGeolocation(); await tracker.permissions.request(); await tracker.permissions.requestBackground(); await tracker.configure({ location: { accuracy: 'high', distanceFilter: 25, interval: 30000 }, notification: { enabled: true, channel: 'wifire-tracking', title: 'WiFire Tecnici', text: 'GPS attivo per il turno', foreground: true }, survival: { stopOnTerminate: false, startOnBoot: true, restartOnKill: true, showsBackgroundLocationIndicator: true } }); tracker.locations.on(location => { void sendEvent('location', { latitude: location.latitude, longitude: location.longitude, accuracy: location.accuracy, recorded_at: location.time }); }); await tracker.tracking.start(); gpsActive = true; get('#location-state').textContent = 'GPS in background attivo'; } catch { get('#location-state').textContent = 'Autorizzazione GPS necessaria'; } syncCheckIn(); });
checkIn.addEventListener('click', async () => { if (!presencePhoto) return; const eventId = await sendEvent('check_in', { signature: canvas.toDataURL('image/png') }); if (eventId !== null) await uploadPhoto(presencePhoto, eventId); render(); });
get('#workflow').addEventListener('click', async event => { const type = (event.target as HTMLElement).dataset.event; if (!type || !workOrder) return; if (type === 'materials') { const ids = [...document.querySelectorAll<HTMLInputElement>('.material:checked')].map(item => Number(item.dataset.materialId)); await request(`/work-orders/${workOrder.id}/materials`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ material_ids: ids }) }); workOrder.materials.forEach(material => material.checked = ids.includes(material.id)); render(); return; } if (['site_photo', 'progress_photo', 'physical_test', 'functional_test', 'test_photo'].includes(type)) { await sendPhotoEvent(type); return; } if (type === 'destination_set') { await sendEvent(type, { destination: prompt('Destinazione cliente') ?? '' }); } else if (type === 'paused' && workOrder.field_status === 'paused') { await sendEvent('resumed'); } else { await sendEvent(type); } render(); });
get<HTMLFormElement>('#login-form').addEventListener('submit', async event => {
  event.preventDefault();

  try {
    const response = await fetch(`${api}/auth/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        email: get<HTMLInputElement>('#email').value,
        password: get<HTMLInputElement>('#password').value,
        device_name: 'WiFire Tecnici',
      }),
    });

    if (!response.ok) {
      const error = await response.json().catch(() => null) as { message?: string } | null;
      get('#connection').textContent = error?.message ?? 'Accesso non riuscito: verifica VPN e credenziali.';

      return;
    }

    token = (await response.json() as { token: string }).token;
    sessionStorage.setItem('wifire_mobile_token', token);

    try {
      await loadAssignedWorkOrder();
      get('#connection').textContent = 'Accesso eseguito tramite VPN aziendale.';
    } catch {
      get('#connection').textContent = 'Accesso eseguito, ma work order non disponibili.';
    }
  } catch {
    get('#connection').textContent = 'Server non raggiungibile: verifica Wi-Fi aziendale e indirizzo del proxy.';
  }
});
window.addEventListener('resize', resizeCanvas); resizeCanvas(); if (token) void loadAssignedWorkOrder().catch(() => sessionStorage.removeItem('wifire_mobile_token'));
