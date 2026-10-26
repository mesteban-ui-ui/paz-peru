<script setup>
import { ref, reactive, computed, watch, nextTick, onMounted, defineProps } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useActasSalidas } from '@/Composables/useActaSalidaPdf.js';

const props = defineProps({ proyecto: Object, user: Object });
const user = usePage().props.auth?.user || null;

const { actaPdf2_downloadPdfFile, actaPdf2_openPdfFile } = useActasSalidas();

const generarPdf = async () => {
  await actaPdf2_downloadPdfFile(form, draft, codigoGenerado, props);
};

const fechaLocalISO = () => {
  const d = new Date();
  const anio = d.getFullYear();
  const mes = String(d.getMonth() + 1).padStart(2, '0');
  const dia = String(d.getDate()).padStart(2, '0');
  return `${anio}-${mes}-${dia}`;
};

/* ---------- Estado ---------- */
const form = reactive({
  codigo1: '',
  codigo2: String(new Date().getFullYear()),
  persona_id: null,
  nombre_encargado: '',
  nombres: '',
  apellidos: '',
  dni: '',
  lugar: '',
  distrito: '',
  fecha: fechaLocalISO(),
  hora: '',
  tipo_uso: '',
  producto_code: '',
  producto_label: '',
  cantidad: '',
  um: ''
});

const personas = ref([]);
const productos = ref([]);
const draft = ref([]);
const productoEncontrado = ref(null);

/* Inventario modal + filtros reducidos (sin Orden / Mostrar / Stock≥) */
const showInventoryModal = ref(false);
const inventoryFilter = reactive({
  q: '',
  solicitado_por: '',
  categoria: '',
  onlyAvailable: true
});
const inventory = ref([]);
const inventoryLoading = ref(false);
const inventoryError = ref(null);

/* opciones derivadas (para selects) */
const inventoryCategorias = ref([]);
const inventorySolicitantes = ref([]);

/* UI predictivos */
const mostrarPersonas = ref(false);
const mostrarSugerencias = ref(false);

/* ---------- util / helpers ---------- */


const volverATabla = () => {
  window.location.href = `/proyectos/${props.proyecto.id}/inventario-salidas`;
};

const codigoGenerado = computed(() => {
  const c1 = String(form.codigo1 || '').padStart(3, '0');
  const c2 = String(form.codigo2 || '').padStart(4, '0');
  return `AE - ${c1} - ${c2}`;
});

const draftTotals = computed(() => {
  const lines = draft.value.length;
  const totalQty = draft.value.reduce((s, it) => s + Number(it.cantidad || 0), 0);
  return { lines, totalQty };
});

const uid = () => Date.now().toString(36) + Math.floor(Math.random() * 10000).toString(36);

/* ---------- axios interceptors (sin logs) ---------- */
axios.interceptors.request.use((config) => config, (err) => Promise.reject(err));
axios.interceptors.response.use((res) => res, (err) => Promise.reject(err));

/* ---------- carga inicial (no asignamos nombre por defecto) ---------- */
onMounted(async () => {
  try {
    // Personas
    const res = await axios.get('/personas');
    personas.value = Array.isArray(res.data) ? res.data : (res.data?.personas || []);
  } catch (e) {
    personas.value = [];
  }

  try {
    // Productos del proyecto
    const r2 = await axios.get(`/proyectos/${props.proyecto.id}/productos`);
    productos.value = Array.isArray(r2.data) ? r2.data.map(normalizeProduct) : [];
  } catch (e) {
    productos.value = [];
  }

  // 🔹 Nombre del usuario autenticado
  if (user && user.name) {
    form.nombre_encargado = user.name;
  }

  // 🔹 Código 2 = año actual (por defecto)
  if (!form.codigo2 || String(form.codigo2).trim() === '') {
    form.codigo2 = String(new Date().getFullYear());
  }

  // 🔹 Obtener siguiente código autoincrementado (por proyecto)
  await fetchUltimoActa();
});


// Parsear "AE - 314 - 2025" y devolver número y año
const parseActaProximo = (str) => {
  if (!str || typeof str !== 'string') return null;
  const m = str.match(/AE\s*-\s*(\d+)\s*-\s*(\d{4})/);
  if (!m) return null;
  return { numero: parseInt(m[1], 10), anio: m[2] };
};

const fetchUltimoActa = async () => {
  // Backend actas: cuenta tanto las actas nuevas como las antiguas de salidas_proyecto_*.
  try {
    const res = await axios.get(`/proyectos/${props.proyecto.id}/actas/proximo`);
    const data = res.data || {};
    const parsed = parseActaProximo(data.proximo);

    if (parsed && Number.isFinite(parsed.numero)) {
      // Guardamos como número (sin ceros). El computed `codigoGenerado` se encarga del padStart.
      form.codigo1 = String(parsed.numero);
      form.codigo2 = String(parsed.anio || new Date().getFullYear());
    } else {
      form.codigo1 = form.codigo1 || '1';
      form.codigo2 = form.codigo2 || String(new Date().getFullYear());
    }
  } catch (err) {
    form.codigo1 = form.codigo1 || '1';
    form.codigo2 = form.codigo2 || String(new Date().getFullYear());
  }
};
/* ---------------- parseDateToISODate (más robusta) ---------------- */
const parseDateToISODate = (v) => {
  if (v === null || typeof v === 'undefined' || v === '') return null;

  // Si ya es YYYY-MM-DD
  if (typeof v === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(v)) return v;

  // Si viene con hora ISO: 2025-10-22T14:23:05Z
  if (typeof v === 'string' && /^\d{4}-\d{2}-\d{2}T/.test(v)) {
    try {
      const d = new Date(v);
      if (!isNaN(d.getTime())) return d.toISOString().slice(0, 10);
    } catch (e) { /* ignore */ }
  }

  // Si viene como timestamp numérico (segundos o ms)
  if (typeof v === 'number' && Number.isFinite(v)) {
    const d = (String(v).length === 10) ? new Date(v * 1000) : new Date(v);
    if (!isNaN(d.getTime())) return d.toISOString().slice(0, 10);
  }

  // Intentar crear Date desde string libre
  try {
    const d = new Date(v);
    if (!isNaN(d.getTime())) return d.toISOString().slice(0, 10);
  } catch (e) { /* ignore */ }

  return null;
};

/* ---------------- normalizeProduct (buscar muchos nombres de fecha) ---------------- */
const normalizeProduct = (p = {}) => {
  // nombres potenciales usados por tu backend para la fecha
  const dateCandidates = [
    p.fecha, p.created_at, p.fecha_registro, p.date, p.createdAt,
    p.timestamp, p.registered_at, p.fecha_creacion, p.fechaAlta, p.created
  ];

  // buscar primer candidato no nulo
  let rawDate = null;
  for (const v of dateCandidates) {
    if (typeof v !== 'undefined' && v !== null && v !== '') {
      rawDate = v;
      break;
    }
  }

  return {
    code: (p.code || p.codigo || p.id || '')?.toString(),
    producto: (p.producto || p.descripcion || p.name || '')?.toString(),
    descripcion: (p.descripcion || p.producto || p.name || '')?.toString(),
    um: (p.um || p.unidad || p.unidad_medida || p.uom || '')?.toString(),
    stock: (typeof p.stock !== 'undefined')
      ? Number(p.stock)
      : (typeof p.cantidad !== 'undefined' ? Number(p.cantidad) : null),
    solicitado_por: (p.solicitado_por || p.solicitante || p.requested_by || '')?.toString(),
    categoria: (p.categoria || p.categoria_id || p.category || '')?.toString(),
    // normalizamos la fecha (YYYY-MM-DD) si se encuentra
    fecha: parseDateToISODate(rawDate),
    // mantenemos raw por si quieres inspeccionar
    raw: p
  };
};

/* ---------------- fetchInventory (asegurar map y log para depurar) ---------------- */
const fetchInventory = async (query = '') => {
  inventoryLoading.value = true;
  inventoryError.value = null;
  try {
    const url = `/proyectos/${props.proyecto.id}/productos${query ? ('?q=' + encodeURIComponent(query)) : ''}`;
    const res = await axios.get(url);

    // INSPECCIÓN: log raw response para ver nombres de campo
    console.debug('fetchInventory - raw data', res.data);

    // Mapear con normalizeProduct — importante
    inventory.value = Array.isArray(res.data) ? res.data.map(normalizeProduct) : [];

    // Log de resultado normalizado para comprobar 'fecha'
    console.debug('fetchInventory - normalized inventory', inventory.value);

    // poblar opciones de filtros (sin duplicados)
    const cats = new Set();
    const sols = new Set();
    inventory.value.forEach(i => { if (i.categoria) cats.add(String(i.categoria)); if (i.solicitado_por) sols.add(String(i.solicitado_por)); });
    inventoryCategorias.value = Array.from(cats).sort();
    inventorySolicitantes.value = Array.from(sols).sort();
  } catch (err) {
    console.error('fetchInventory error', err);
    inventoryError.value = err?.response?.data?.message || err?.message || 'Error';
    inventory.value = [];
    inventoryCategorias.value = [];
    inventorySolicitantes.value = [];
  } finally {
    inventoryLoading.value = false;
  }
};


/* ---------- Personas predictivo ---------- */
const separarNombrePersona = (nombre = '') => {
  const partes = String(nombre).trim().split(/\s+/).filter(Boolean);
  if (partes.length <= 1) return { nombres: partes[0] || '', apellidos: '' };
  if (partes.length === 2) return { nombres: partes[0], apellidos: partes[1] };
  return { nombres: partes.slice(0, -2).join(' '), apellidos: partes.slice(-2).join(' ') };
};

const personasFiltradas = computed(() => {
  const q = `${form.nombres || ''} ${form.apellidos || ''}`.toLowerCase().trim();
  if (!q) return personas.value.slice(0, 12);
  return personas.value.filter(p =>
    ((p.nombre || '') + ' ' + (p.distrito || '') + ' ' + (p.lugar || '')).toLowerCase().includes(q)
  ).slice(0, 12);
});

const onPersonaInput = (e) => {
  form.nombres = e?.target?.value ?? form.nombres;
  form.persona_id = null;
  mostrarPersonas.value = String(form.nombres || '').trim().length > 0;
};

const seleccionarPersona = (p) => {
  if (!p) return;
  const { nombres, apellidos } = separarNombrePersona(p.nombre);
  form.persona_id = p.id ?? null;
  form.nombres = nombres;
  form.apellidos = apellidos;
  form.lugar = p.lugar || '';
  form.distrito = p.distrito || '';
  mostrarPersonas.value = false;
  nextTick(() => {
    const el = document.querySelector('#producto_code');
    if (el) el.focus();
  });
};

/* ---------- Productos predictivo (local) ---------- */
const productosFiltrados = computed(() => {
  const q = String(form.producto_code || '').toLowerCase().trim();
  if (!q) return [];
  return productos.value.filter(p =>
    ((p.code || '') + ' ' + (p.producto || '') + ' ' + (p.descripcion || '')).toLowerCase().includes(q)
  ).slice(0, 12);
});

const onProductoInput = (e) => {
  form.producto_code = e?.target?.value ?? form.producto_code;
  productoEncontrado.value = null;
  mostrarSugerencias.value = String(form.producto_code || '').trim().length > 0;
};

const seleccionarProducto = (p) => {
  if (!p) return;
  const normalized = (p && p.code) ? p : normalizeProduct(p);
  form.producto_code = normalized.code || normalized.producto || '';
  form.producto_label = normalized.producto || normalized.descripcion || '';
  form.um = normalized.um || form.um;
  form.stock_actual = normalized.stock ?? null;
  productoEncontrado.value = normalized;
  mostrarSugerencias.value = false;
  nextTick(() => {
    const el = document.querySelector('#producto_code');
    if (el) el.focus();
  });
};

/* ---------- Draft helpers ---------- */
const resetProductFields = () => { form.producto_code = ''; form.producto_label = ''; form.cantidad = 1; form.um = ''; productoEncontrado.value = null; };

const findProductByCode = (code) => {
  if (!code) return undefined;
  const c = String(code).toLowerCase().trim();
  let found = productos.value.find(p => (p.code || '').toLowerCase() === c);
  if (found) return found;
  found = productos.value.find(p => (p.producto || '').toLowerCase() === c);
  if (found) return found;
  found = productos.value.find(p => (p.code || '').toLowerCase().includes(c) || (p.producto || '').toLowerCase().includes(c) || (p.descripcion || '').toLowerCase().includes(c));
  return found;
};

const addToDraft = () => {
  if (!form.producto_code && !form.producto_label) {
    Swal.fire('Falta producto', 'Selecciona o escribe un producto.', 'warning');
    return;
  }
  if (!form.cantidad || Number(form.cantidad) <= 0) {
    Swal.fire('Cantidad inválida', 'La cantidad debe ser mayor a 0.', 'warning');
    return;
  }

  // buscar producto conocido (si fue seleccionado del inventario)
  const prodFound = findProductByCode(form.producto_code || form.producto_label);
  const prod = prodFound || (productoEncontrado.value ? productoEncontrado.value : null);
  const prodStock = prod ? (typeof prod.stock === 'number' ? Number(prod.stock) : null) : null;

  // calcular cantidad ya en borrador para este producto+um
  const unit = (prod && prod.um) ? prod.um : (form.um || 'UNIDAD');
  const prodCodeKey = (prod && prod.code) ? String(prod.code) : String(form.producto_code || form.producto_label);
  const existing = draft.value.find(d => String(d.producto_code) === prodCodeKey && d.um === unit);
  const cantidadEnDraft = existing ? Number(existing.cantidad || 0) : 0;
  const nuevoTotal = cantidadEnDraft + Number(form.cantidad);

  // si hay stock conocido, validar
  if (prodStock !== null && !Number.isNaN(prodStock)) {
    if (nuevoTotal > prodStock) {
      Swal.fire('Stock insuficiente', `Disponibles: ${prodStock - cantidadEnDraft} (stock total ${prodStock}). No puedes agregar ${form.cantidad} más.`, 'warning');
      return;
    }
  }

  // proceder a agregar (mismo comportamiento que antes)
  if (existing) existing.cantidad = Number(existing.cantidad) + Number(form.cantidad);
  else draft.value.push({
    id: uid(),
    producto_code: prod ? (prod.code || prod.producto) : (form.producto_code || form.producto_label),
    producto: prod ? (prod.producto || prod.descripcion || prod.code) : (form.producto_label || form.producto_code || '—'),
    producto_label: form.producto_label || (prod ? (prod.producto || prod.descripcion) : ''),
    descripcion: prod ? (prod.descripcion || '') : '',
    um: unit,
    cantidad: Number(form.cantidad)
  });

  Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `Agregado: ${form.producto_label || (prod && prod.producto) || ''} — ${form.cantidad} ${unit}`, timer: 1200, showConfirmButton: false });
  resetProductFields();
  nextTick(() => { const el = document.querySelector('#producto_code'); if (el) el.focus(); });
};


const editDraftItem = (id) => {
  const it = draft.value.find(d => d.id === id);
  if (!it) return;

  // intentar localizar producto en inventario para conocer stock
  const found = findProductByCode(it.producto_code);
  const prodStock = found ? (typeof found.stock === 'number' ? Number(found.stock) : null) : null;

  Swal.fire({
    title: `Editar ${it.producto}`,
    html: `<label class="swal2-label">Cantidad</label><input id="swal-cant" type="number" min="0.0001" step="0.0001" value="${it.cantidad}" class="swal2-input"><label class="swal2-label">Unidad (UM)</label><input id="swal-um" type="text" value="${it.um}" class="swal2-input">`,
    preConfirm: () => {
      const v = Number(document.getElementById('swal-cant').value || 0);
      const um = document.getElementById('swal-um').value || 'UNIDAD';
      if (!v || v <= 0) Swal.showValidationMessage('Cantidad inválida');

      // calcular cantidad total en draft para este producto (sumando otros items excepto el que editamos)
      const cantidadOtros = draft.value.reduce((s, d) => {
        if (d.id === id) return s;
        if (String(d.producto_code) === String(it.producto_code) && d.um === um) return s + Number(d.cantidad || 0);
        return s;
      }, 0);
      const totalPropuesto = cantidadOtros + v;

      if (prodStock !== null && !Number.isNaN(prodStock) && totalPropuesto > prodStock) {
        Swal.showValidationMessage(`Stock insuficiente. Disponibles: ${prodStock - cantidadOtros} (stock total ${prodStock}).`);
      }

      return { v, um };
    }
  }).then(res => {
    if (res.isConfirmed) {
      it.cantidad = Number(res.value.v);
      it.um = res.value.um;
      Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Actualizado', timer: 1000, showConfirmButton: false });
    }
  });
};

const removeDraftItem = (id) => {
  Swal.fire({ title: '¿Eliminar item?', text: 'Se quitará del borrador.', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar' }).then(r => { if (r.isConfirmed) { draft.value = draft.value.filter(d => d.id !== id); Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Eliminado', timer: 900, showConfirmButton: false }); } });
};

const moveDraftItem = (id, dir) => {
  const idx = draft.value.findIndex(i => i.id === id); if (idx === -1) return; const newIdx = idx + (dir === 'up' ? -1 : 1); if (newIdx < 0 || newIdx >= draft.value.length) return; const arr = draft.value; const [item] = arr.splice(idx, 1); arr.splice(newIdx, 0, item); draft.value = [...arr];
};

const clearDraft = () => { draft.value = []; resetProductFields(); };

/* ---------- Finalizar guardado ---------- */
const showValidationErrors = (errs) => {
  const items = Object.keys(errs || {}).map(f => errs[f].map(m => `<li><strong>${f}:</strong> ${m}</li>`).join('')).join('');
  const html = `<ul style="text-align:left; margin:0; padding-left:1em;">${items}</ul>`;
  Swal.fire({ title: 'Errores de validación', html, icon: 'error' });
};

const validarBorrador = () => {
  if (!draft.value.length) { Swal.fire('Borrador vacío', 'Agrega al menos un item antes de finalizar.', 'warning'); return false; }
  if (!form.nombres || !form.apellidos || !form.lugar || !form.distrito) { Swal.fire('Falta información', 'Completa nombres, apellidos, lugar y distrito.', 'warning'); return false; }
  return true;
};

const buildSalidaRecords = () => {
  const nombreCompleto = `${form.nombres || ''} ${form.apellidos || ''}`.trim();

  return draft.value.map(it => ({
    n_acta: codigoGenerado.value,
    nombre_encargado: form.nombre_encargado || user?.name || null,
    persona_id: form.persona_id ?? null,
    nombre: nombreCompleto,
    nombres: form.nombres,
    apellidos: form.apellidos,
    lugar: form.lugar,
    distrito: form.distrito,
    fecha: form.fecha,
    hora: form.hora || null,
    dni: form.dni || null,
    tipo_uso: form.tipo_uso || null,
    producto_code: it.producto_code,
    producto: it.producto,
    producto_label: it.producto_label || it.producto,
    um: it.um,
    cantidad: it.cantidad
  }));
};

const guardarSalida = async () => {
  const records = buildSalidaRecords();
  return axios.post(`/proyectos/${props.proyecto.id}/salidas`, { items: records });
};

const resetFormulario = () => {
  draft.value = [];
  form.persona_id = null;
  form.nombres = '';
  form.apellidos = '';
  form.dni = '';
  form.hora = '';
  form.lugar = '';
  form.distrito = '';
  form.tipo_uso = '';
  form.fecha = fechaLocalISO();
  resetProductFields();
  incrementCombinedCode2(1);
};

const finalizeSave = async (options = { maintain: false }) => {
  if (!validarBorrador()) return;

  const nActaValue = codigoGenerado.value;
  const confirmed = await Swal.fire({ title: options.maintain ? 'Guardar y mantener?' : 'Finalizar y guardar?', text: options.maintain ? 'Se guardará la acta y se te entregará un nuevo código.' : 'Se guardará la acta (registrada).', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, guardar', cancelButtonText: 'Cancelar' });
  if (!confirmed.isConfirmed) return;

  try {
    Swal.fire({ title: 'Guardando...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    const res = await guardarSalida();
    Swal.close();
    if (res.data?.success) {
      Swal.fire({ icon: 'success', title: 'Guardado', html: `Acta: <strong>${nActaValue}</strong>` });
      if (options.maintain) {
        draft.value = [];
        resetProductFields();
        incrementCombinedCode2(1);
      } else {
        resetFormulario();
      }
      await fetchActasGuardadas();
    } else {
      Swal.fire('Error', res.data?.error || 'La petición no devolvió success=true', 'error');
    }
  } catch (error) {
    Swal.close();
    if (error.response?.status === 422 && error.response.data?.errors) showValidationErrors(error.response.data.errors);
    else Swal.fire('Error', 'Ocurrió un problema guardando el borrador. Revisa la consola.', 'error');
  }
};

/* ---------- Guardar la salida y generar el acta para imprimir ---------- */
const guardarEImprimirActa = async () => {
  if (!validarBorrador()) return;

  const nActaValue = codigoGenerado.value;

  try {
    Swal.fire({ title: 'Guardando acta...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    const res = await guardarSalida();
    Swal.close();

    if (!res.data?.success) {
      Swal.fire('Error', res.data?.error || 'No se pudo guardar la salida.', 'error');
      return;
    }

    Swal.fire({ icon: 'success', title: 'Guardado', html: `Acta: <strong>${nActaValue}</strong>`, timer: 1200, showConfirmButton: false });

    await actaPdf2_downloadPdfFile(form, draft, codigoGenerado, props);

    resetFormulario();
    await fetchActasGuardadas();
    await fetchUltimoActa();
  } catch (error) {
    Swal.close();
    if (error.response?.status === 422 && error.response.data?.errors) {
      const errs = Object.values(error.response.data.errors).flat();
      Swal.fire('Error de validación', errs.join('<br>'), 'error');
      return;
    }
    Swal.fire('Error', error.response?.data?.message || 'No se pudo guardar e imprimir el acta.', 'error');
  }
};

/* ---------- Código acta helpers (números) ---------- */
const codeParts2 = ['codigo1', 'codigo2'];
const codeSizes2 = [3, 4];
const totalCodeLength2 = codeSizes2.reduce((a, b) => a + b, 0);
const getCombinedCodeString2 = () => codeParts2.map((p, i) => String(form[p] || '').padStart(codeSizes2[i], '0')).join('');
const setCombinedCodeFromNumber2 = (num) => {
  const s = String(num).padStart(totalCodeLength2, '0'); let pos = 0;
  codeParts2.forEach((p, i) => { const len = codeSizes2[i]; form[p] = s.slice(pos, pos + len); pos += len; });
};
const incrementCombinedCode2 = (delta = 1) => {
  if (codeSizes2.length === 2 && codeSizes2[1] === 4) {
    const cur1 = parseInt(String(form.codigo1 || '0').replace(/\D/g, ''), 10) || 0;
    let nxt1 = cur1 + delta;
    if (nxt1 < 0) nxt1 = 0;
    const limit1 = Math.pow(10, codeSizes2[0]) - 1;
    if (nxt1 > limit1) nxt1 = limit1;
    form.codigo1 = String(nxt1).padStart(codeSizes2[0], '0');
    return;
  }
  const cur = parseInt(getCombinedCodeString2().replace(/\D/g, ''), 10) || 0;
  const nxt = cur + delta;
  setCombinedCodeFromNumber2(nxt);
};

/* ---------- Actas guardadas del proyecto (reimprimir) ---------- */
const actasGuardadas = ref([]);
const actasCargando = ref(false);
const filtroActas = ref('');

const fetchActasGuardadas = async () => {
  actasCargando.value = true;
  try {
    const res = await axios.get(`/proyectos/${props.proyecto.id}/actas`);
    actasGuardadas.value = Array.isArray(res.data?.actas) ? res.data.actas : [];
  } catch (err) {
    console.error('fetchActasGuardadas error', err);
    actasGuardadas.value = [];
  } finally {
    actasCargando.value = false;
  }
};

const actasFiltradas = computed(() => {
  const q = String(filtroActas.value || '').trim().toLowerCase();
  if (!q) return actasGuardadas.value;

  return actasGuardadas.value.filter((a) => {
    const fecha = String(a.fecha || '');
    const [anio, mes, dia] = fecha.split('-');
    const fechaDMA = dia && mes && anio ? `${dia}/${mes}/${anio}` : '';
    const fechaDMA2 = dia && mes && anio ? `${dia}-${mes}-${anio}` : '';
    const hay = `${a.n_acta || ''} ${fecha} ${fechaDMA} ${fechaDMA2} ${a.created_at || ''}`.toLowerCase();
    return hay.includes(q);
  });
});

const formatFechaCreacion = (value) => {
  if (!value) return '';
  const raw = String(value);
  const iso = raw.includes('T') ? raw : raw.replace(' ', 'T') + 'Z';
  const fecha = new Date(iso);
  if (Number.isNaN(fecha.getTime())) return raw.slice(0, 10);
  return fecha.toLocaleString('es-PE', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  });
};

const actaFormData = (acta) => ({
  nombre: acta.nombre || '',
  nombres: acta.nombres || acta.nombre || '',
  apellidos: acta.apellidos || '',
  dni: acta.dni || '',
  lugar: acta.lugar || '',
  distrito: acta.distrito || '',
  fecha: acta.fecha || '',
  hora: acta.hora || '',
  tipo_uso: acta.tipo_uso || '',
});

const reimprimirActa = async (acta) => {
  if (acta?.url_imprimir) {
    window.open(acta.url_imprimir, '_blank');
    return;
  }

  await actaPdf2_downloadPdfFile(actaFormData(acta), { value: acta.items || [] }, { value: acta.n_acta }, props);
};

const verActa = async (acta) => {
  if (acta?.url_imprimir) {
    window.open(acta.url_imprimir, '_blank');
    return;
  }

  await actaPdf2_openPdfFile(actaFormData(acta), { value: acta.items || [] }, { value: acta.n_acta }, props);
};

onMounted(() => {
  fetchActasGuardadas();
});

/* ---------- Inventario helpers ---------- */
const debounce = (fn, wait = 300) => {
  let t = null;
  return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), wait); };
};


const debouncedFetchInventory = debounce((q) => { fetchInventory(q); }, 300);
const openInventory = async () => { showInventoryModal.value = true; inventoryFilter.q = ''; await nextTick(); fetchInventory(); };
const closeInventory = () => { showInventoryModal.value = false; };
const selectInventoryProduct = (p) => {
  const normalized = (p && p.code) ? p : normalizeProduct(p);
  form.producto_code = normalized.code || normalized.id || '';
  form.producto_label = normalized.producto || normalized.descripcion || '';
  form.um = normalized.um || form.um;
  form.stock_actual = normalized.stock ?? null;
  productoEncontrado.value = normalized;
  showInventoryModal.value = false;
  nextTick(() => { const el = document.querySelector('#producto_code'); if (el) el.focus(); });
};


// Valida las fechas, normaliza a YYYY-MM-DD, y vuelve a traer inventario (si tu backend acepta params desde/hasta)
const filtrarPorFechas = async () => {
  const desde = parseDateToISODate(inventoryFilter.fecha_desde);
  const hasta = parseDateToISODate(inventoryFilter.fecha_hasta);

  if (!desde && !hasta) {
    Swal.fire('Fechas inválidas', 'Selecciona una fecha "Desde" o "Hasta" válida.', 'warning');
    return;
  }

  if (desde && hasta && new Date(desde) > new Date(hasta)) {
    Swal.fire('Rango inválido', 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".', 'warning');
    return;
  }

  // Guardamos en formato ISO (YYYY-MM-DD) para que el computed y la UI usen valores robustos
  inventoryFilter.fecha_desde = desde;
  inventoryFilter.fecha_hasta = hasta;

  // Intentar pedir al servidor con los parámetros (si tu endpoint los soporta).
  // Si no los soporta, este fetch no romperá nada y el filtro se aplicará cliente-side en computed (ver abajo).
  const params = new URLSearchParams();
  if (inventoryFilter.q) params.append('q', inventoryFilter.q);
  if (desde) params.append('desde', desde);
  if (hasta) params.append('hasta', hasta);
  if (inventoryFilter.solicitado_por) params.append('solicitado_por', inventoryFilter.solicitado_por);
  if (inventoryFilter.categoria) params.append('categoria', inventoryFilter.categoria);
  if (inventoryFilter.onlyAvailable) params.append('onlyAvailable', '1');

  // fetchInventory espera el string query (ej: 'q=foo&desde=2025-01-01')
  await fetchInventory(params.toString());
};

// filtros robustos: evita bugs cuando categoria/solicitante son null/undefined
const filteredInventory = computed(() => {
  const q = String(inventoryFilter.q || '').toLowerCase().trim();
  const cat = String(inventoryFilter.categoria || '').toLowerCase().trim();
  const sol = String(inventoryFilter.solicitado_por || '').toLowerCase().trim();
  const onlyAvailable = Boolean(inventoryFilter.onlyAvailable);

  // Normalizar las fechas del filtro a ISO (si vienen en otro formato)
  const desdeIso = parseDateToISODate(inventoryFilter.fecha_desde);
  const hastaIso = parseDateToISODate(inventoryFilter.fecha_hasta);

  // Función de ayuda para comparar fechas (itemFecha y desde/hasta son YYYY-MM-DD)
  const withinDateRange = (itemFecha) => {
    if (!itemFecha) return (desdeIso === null && hastaIso === null); // si filtro por fechas definido y item no tiene fecha -> excluir
    if (!desdeIso && !hastaIso) return true;
    const itemTs = new Date(itemFecha + 'T00:00:00').getTime();
    if (desdeIso && itemTs < new Date(desdeIso + 'T00:00:00').getTime()) return false;
    if (hastaIso && itemTs > new Date(hastaIso + 'T23:59:59').getTime()) return false;
    return true;
  };

  let arr = inventory.value.filter(item => {
    // Normalizar campos defensivamente
    const stockVal = (typeof item.stock !== 'undefined' && item.stock !== null) ? Number(item.stock) : null;

    if (onlyAvailable && stockVal !== null && stockVal <= 0) return false; // excluir cuando stock 0

    if (cat && !(String(item.categoria || '').toLowerCase().includes(cat))) return false;
    if (sol && !(String(item.solicitado_por || '').toLowerCase().includes(sol))) return false;

    // Filtrar por fecha (si al menos una fecha fue definida en el filtro)
    if (desdeIso || hastaIso) {
      if (!withinDateRange(item.fecha)) return false;
    }

    if (!q) return true;
    const hay = (
      (item.producto || '') + ' ' +
      (item.descripcion || '') + ' ' +
      (String(item.code || item.id || '') || '') + ' ' +
      (String(item.categoria || '') || '') + ' ' +
      (String(item.solicitado_por || '') || '') + ' ' +
      (String(item.fecha || '') || '')
    ).toLowerCase();
    return hay.includes(q);
  });

  return arr;
});


watch(() => inventoryFilter.q, (q) => { debouncedFetchInventory(String(q || '').trim()); });

const scheduleHidePersonas = () => {
  window.setTimeout(() => {
    mostrarPersonas.value = false;
  }, 180);
};

const scheduleHideSugerencias = () => {
  window.setTimeout(() => {
    mostrarSugerencias.value = false;
  }, 180);
};

const stockDisponibleActual = computed(() => {
  if (form.stock_actual === null || form.stock_actual === undefined) {
    return null; // No hay información de stock
  }

  // Buscar si este producto ya está en el borrador
  const productoEnBorrador = draft.value.find(item =>
    String(item.producto_code) === String(form.producto_code) &&
    item.um === form.um
  );

  const cantidadEnBorrador = productoEnBorrador ? Number(productoEnBorrador.cantidad) : 0;
  const stockDisponible = Number(form.stock_actual) - cantidadEnBorrador;

  return Math.max(0, stockDisponible); // No puede ser negativo
});

// Computed para saber si mostrar la información de stock
const mostrarInfoStock = computed(() => {
  return form.producto_code && form.stock_actual !== null && form.stock_actual !== undefined;
});

</script>

<template>
  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto p-6">
      <h2 class="text-2xl font-bold mb-4 text-gray-900 dark:text-gray-100">Registrar Salida</h2>

      <div class="grid grid-cols-12 gap-6">
        <!-- Formulario principal -->
        <section class="col-span-8 bg-white dark:bg-gray-800 p-6 rounded shadow">
          <!-- N° Acta -->
          <div class="mb-4">
            <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">N° Acta</label>
            <div class="flex items-center gap-2">
              <span class="px-3 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 rounded">AE -</span>

              <input v-model="form.codigo1" maxlength="3" aria-label="Código 1"
                class="px-3 py-2 rounded w-24 text-center bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-300" />

              <span class="px-2 text-gray-700 dark:text-gray-300">-</span>

              <input v-model="form.codigo2" maxlength="4" aria-label="Código 2"
                class="px-3 py-2 rounded w-28 text-center bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-300" />

              <div class="ml-4 text-sm text-gray-600 dark:text-gray-300">
                Código generado: <strong class="text-gray-900 dark:text-gray-100">{{ codigoGenerado }}</strong>
              </div>
            </div>
          </div>
          <!-- Encargado -->
          <div class="mt-5">
            <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">
              Nombre del encargado
            </label>
            <input v-model="form.nombre_encargado" type="text" readonly class="w-full p-2 rounded bg-gray-100 dark:bg-gray-600 text-gray-900 dark:text-gray-100 
           border border-gray-300 dark:border-gray-500 focus:outline-none cursor-not-allowed" />
            <div class="mt-5"></div>
          </div>

          <!-- Persona (predictivo) -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Nombres</label>

              <div class="relative">
                <div class="flex gap-2">
                  <input id="persona_nombre" v-model="form.nombres" @input="onPersonaInput"
                    @focus="mostrarPersonas = String(form.nombres || '').trim().length > 0" @blur="scheduleHidePersonas"
                    placeholder="Escribe nombres..."
                    class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none"
                    autocomplete="off" />

                  <button type="button" @click="mostrarPersonas = !mostrarPersonas"
                    class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded focus:outline-none focus:ring-2 focus:ring-indigo-300"
                    aria-label="Mostrar personas">
                    Personas
                  </button>
                </div>

                <!-- Predictivo personas -->
                <ul v-if="mostrarPersonas && personasFiltradas.length > 0"
                  class="absolute z-10 dark:text-white bg-white dark:bg-gray-700 border rounded w-full mt-1 max-h-40 overflow-auto shadow-lg">
                  <li v-for="p in personasFiltradas" :key="p.id" @mousedown.prevent="seleccionarPersona(p)"
                    class="p-2 cursor-pointer hover:bg-gray-200 dark:hover:bg-gray-600">
                    {{ p.nombre }} <span class="text-xs text-gray-500 dark:text-gray-400">— {{ p.distrito || p.lugar ||
                      '' }}</span>
                  </li>
                </ul>
              </div>

              <label class="block font-semibold mt-3 mb-1 text-gray-700 dark:text-gray-200">Apellidos</label>
              <input v-model="form.apellidos" type="text" placeholder="Escribe apellidos..."
                @input="form.persona_id = null"
                class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none"
                autocomplete="off" />

              <!-- hidden persona_id (se queda vacío si es persona nueva) -->
              <input type="hidden" :value="form.persona_id" />

              <label class="block font-semibold mt-3 mb-1 text-gray-700 dark:text-gray-200">DNI</label>
              <input v-model="form.dni" type="text" placeholder="Opcional"
                class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
            </div>

            <!-- Lugar y distrito -->
            <div>
              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Lugar</label>
              <input v-model="form.lugar"
                class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />

              <label class="block font-semibold mt-3 mb-1 text-gray-700 dark:text-gray-200">Distrito</label>
              <input v-model="form.distrito"
                class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
            </div>
          </div>

          <!-- Fecha -->
          <div class="mt-4">
            <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Fecha</label>
            <input v-model="form.fecha" type="date"
              class="p-2 rounded bg-white dark:bg-gray-700 w-full text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
          </div>

          <!-- Hora y tipo de uso -->
          <div class="mt-4 grid grid-cols-2 gap-4">
            <div>
              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Hora</label>
              <input v-model="form.hora" type="time"
                class="p-2 rounded bg-white dark:bg-gray-700 w-full text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
            </div>

            <div>
              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Tipo de uso</label>
              <select v-model="form.tipo_uso"
                class="p-2 rounded bg-white dark:bg-gray-700 w-full text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none">
                <option value="">Seleccione...</option>
                <option value="personal">Personal</option>
                <option value="comunidad">Comunidad</option>
                <option value="capacitacion">Capacitación</option>
                <option value="operativo">Operativo</option>
              </select>
            </div>
          </div>

          <hr class="my-4 border-gray-200 dark:border-gray-700" />

          <!-- Producto -->
          <div class="grid grid-cols-4 gap-3 items-end">
            <div class="col-span-2">
              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">Código / Producto</label>
              <div class="flex gap-2 relative">
                <input id="producto_code" v-model="form.producto_code" @input="onProductoInput"
                  @focus="mostrarSugerencias = String(form.producto_code || '').trim().length > 0"
                  @blur="scheduleHideSugerencias" placeholder="Escribe código o nombre..."
                  class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
                <button type="button" @click="openInventory"
                  class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded focus:outline-none focus:ring-2 focus:ring-indigo-300">
                  Inventario
                </button>

                <!-- Predictivo productos (local) -->
                <ul v-if="mostrarSugerencias && productosFiltrados.length > 0"
                  class="absolute z-10 dark:text-white bg-white dark:bg-gray-700 border rounded w-full mt-1 max-h-40 overflow-auto shadow-lg">
                  <li v-for="p in productosFiltrados" :key="p.code || p.raw?.id"
                    @mousedown.prevent="seleccionarProducto(p)"
                    class="p-2 cursor-pointer hover:bg-gray-200 dark:hover:bg-gray-600">
                    {{ p.producto || p.descripcion || p.code }}
                  </li>
                </ul>
              </div>

              <!-- Resumen del producto elegido -->
              <div v-if="form.producto_label" class="col-span-4">
                <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">
                  Producto seleccionado
                </label>
                <div class="p-3 rounded bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600">
                  <div class="text-base font-medium text-gray-900 dark:text-gray-100">
                    {{ form.producto_label }}
                  </div>
                  <div class="text-sm text-gray-600 dark:text-gray-300">
                    Código: <strong>{{ form.producto_code }}</strong> • UM: <strong>{{ form.um || '—' }}</strong>
                  </div>
                </div>
              </div>

            </div>

            <!-- Cantidad -->
            <div>
              <div v-if="mostrarInfoStock" class="mb-2">
                <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">
                  Stock Disponible
                </label>
                <div :class="{
                  'text-green-600 font-bold': stockDisponibleActual > 0,
                  'text-red-600 font-bold': stockDisponibleActual <= 0,
                  'text-sm': true
                }">
                  <span v-if="stockDisponibleActual > 0">
                    ✅ {{ stockDisponibleActual }} disponibles
                    <span class="text-xs text-gray-500">
                      (stock total: {{ form.stock_actual }})
                    </span>
                  </span>
                  <span v-else>
                    ❌ Sin stock disponible
                    <span class="text-xs text-gray-500">
                      (stock total: {{ form.stock_actual }})
                    </span>
                  </span>
                </div>
              </div>
              <div v-else class="mb-2">
                <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">
                  Stock Disponible
                </label>
                <div class="text-sm text-gray-500">
                  ⏸️ Selecciona un producto para ver stock
                </div>
              </div>

              <label class="block font-semibold mb-1 text-gray-700 dark:text-gray-200">
                Cantidad a retirar
              </label>

              <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">
                Unidad: <span class="font-semibold text-indigo-600">{{ form.um || '—' }}</span>
              </p>

              <div class="flex gap-2 items-center">
                <input type="number" min="0.0001" step="0.0001" v-model.number="form.cantidad"
                  class="w-full p-2 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-700 focus:outline-none" />
              </div>

              <!-- Validación en tiempo real -->
              <div v-if="mostrarInfoStock && form.cantidad > stockDisponibleActual" class="text-xs text-red-600 mt-1">
                ⚠️ La cantidad excede el stock disponible
              </div>
            </div>

            <!-- UM y acciones -->
            <div>
              <div class="mt-2 flex gap-2">
                <button type="button" @click="addToDraft"
                  class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded focus:outline-none focus:ring-2 focus:ring-blue-300">
                  Agregar
                </button>
              </div>
            </div>
          </div>

          <!-- Botones principales -->
          <div class="mt-6 flex gap-3">
            <button @click="finalizeSave({ maintain: false })"
              class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded focus:outline-none focus:ring-2 focus:ring-green-300">
              Finalizar y Guardar
            </button>

            <button @click="guardarEImprimirActa"
              class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded focus:outline-none focus:ring-2 focus:ring-blue-300">
              Guardar e imprimir
            </button>

            <button @click="clearDraft"
              class="bg-gray-200 dark:bg-gray-600 hover:bg-gray-300 dark:hover:bg-gray-500 px-4 py-2 rounded text-gray-800 dark:text-gray-100 focus:outline-none">
              Limpiar borrador
            </button>

            <button type="button" @click="volverATabla"
              class="ml-auto bg-gray-500 text-white px-4 py-2 rounded hover:bg-gray-700 focusable">
              ↩ Volver
            </button>

          </div>
        </section>

        <!-- Panel derecho (borrador) -->
        <aside class="col-span-4">
          <div class="bg-white dark:bg-gray-900 p-4 rounded shadow mb-4">
            <h3 class="font-bold mb-2 text-gray-900 dark:text-gray-100">Borrador de Acta</h3>

            <div class="text-sm text-gray-600 dark:text-gray-300 mb-3">
              Acta provisional: <strong class="text-gray-900 dark:text-gray-100">{{ codigoGenerado }}</strong>
            </div>

            <div v-if="!draft.length"
              class="p-4 text-sm text-gray-500 dark:text-gray-400 border rounded bg-gray-50 dark:bg-gray-800">
              Aún no hay items en el borrador.
            </div>

            <ul v-else class="space-y-2 max-h-56 overflow-auto">
              <li v-for="(it, idx) in draft" :key="it.id"
                class="flex items-center justify-between p-2 border rounded bg-gray-50 dark:bg-gray-800 hover:bg-gray-100 dark:hover:bg-gray-700">
                <div>
                  <div class="font-medium text-gray-900 dark:text-gray-100">
                    {{ idx + 1 }}. {{ it.producto }} <span class="text-xs text-gray-500 dark:text-gray-400">({{ it.um
                      }})</span>
                  </div>
                  <div class="text-sm text-gray-500 dark:text-gray-400">
                    Código: {{ it.producto_code }} — Cant: <strong>{{ it.cantidad }}</strong>
                  </div>
                </div>

                <div class="flex flex-col items-end gap-1">
                  <div class="flex gap-1">
                    <button @click="moveDraftItem(it.id, 'up')"
                      class="px-2 py-1 text-xs border rounded bg-white dark:bg-gray-700">↑</button>
                    <button @click="moveDraftItem(it.id, 'down')"
                      class="px-2 py-1 text-xs border rounded bg-white dark:bg-gray-700">↓</button>
                    <button @click="editDraftItem(it.id)"
                      class="px-2 py-1 text-xs border rounded bg-white dark:bg-gray-700">✏️</button>
                    <button @click="removeDraftItem(it.id)"
                      class="px-2 py-1 text-xs border rounded text-red-600 bg-white dark:bg-gray-700">🗑</button>
                  </div>
                </div>
              </li>
            </ul>

            <div class="mt-3 border-t pt-3 border-gray-200 dark:border-gray-700">
              <div class="text-sm text-gray-600 dark:text-gray-300">Líneas: <strong>{{ draftTotals.lines }}</strong>
              </div>
              <div class="text-sm text-gray-600 dark:text-gray-300">Total cantidad (suma numérica): <strong>{{
                draftTotals.totalQty }}</strong>
              </div>
              <div class="mt-2">
                <button @click.stop="generarPdf"
                  class="w-full bg-purple-600 hover:bg-purple-700 text-white px-3 py-2 rounded focus:outline-none focus:ring-2 focus:ring-purple-300">
                  Generar Acta (Plantilla)
                </button>
              </div>
            </div>
          </div>

          <!-- Actas ya guardadas del proyecto -->
          <div class="bg-white dark:bg-gray-900 p-4 rounded shadow">
            <div class="flex items-center justify-between mb-2">
              <h3 class="font-bold text-gray-900 dark:text-gray-100">Actas del proyecto</h3>
              <div class="flex items-center gap-1">
                <Link :href="`/proyectos/${proyecto.id}/actas/panel`"
                  class="px-2 py-1 text-xs rounded bg-blue-600 hover:bg-blue-700 text-white">
                  Gestionar
                </Link>
                <button @click="fetchActasGuardadas"
                  class="px-2 py-1 text-xs rounded bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100">
                  Actualizar
                </button>
              </div>
            </div>

            <div class="mb-2">
              <input v-model="filtroActas" type="search" placeholder="Buscar por fecha o N° acta..."
                class="w-full p-2 text-sm border rounded bg-white dark:bg-gray-800 dark:border-gray-700 dark:text-gray-100" />
            </div>

            <div v-if="actasCargando" class="text-sm text-gray-500 dark:text-gray-400">Cargando…</div>

            <div v-else-if="!actasGuardadas.length"
              class="p-3 text-sm text-gray-500 dark:text-gray-400 border rounded bg-gray-50 dark:bg-gray-800">
              Aún no hay actas guardadas.
            </div>

            <div v-else-if="!actasFiltradas.length"
              class="p-3 text-sm text-gray-500 dark:text-gray-400 border rounded bg-gray-50 dark:bg-gray-800">
              No hay actas que coincidan con la búsqueda.
            </div>

            <ul v-else class="space-y-2 overflow-y-auto pr-1" style="max-height: 41rem;">
              <li v-for="a in actasFiltradas" :key="a.id"
                class="flex items-center justify-between gap-2 p-2 border rounded bg-gray-50 dark:bg-gray-800">
                <div class="min-w-0">
                  <div class="font-medium text-gray-900 dark:text-gray-100 truncate">
                    {{ a.n_acta }}
                  </div>
                  <div class="text-xs text-gray-500 dark:text-gray-400 truncate">
                    {{ a.nombre }}
                  </div>
                  <div v-if="a.created_at" class="text-[11px] text-gray-400 dark:text-gray-500 truncate">
                    Creada: {{ formatFechaCreacion(a.created_at) }}
                  </div>
                </div>
                <div class="flex flex-shrink-0 items-center gap-1">
                  <button @click="verActa(a)"
                    class="px-2 py-1 text-xs rounded bg-gray-600 hover:bg-gray-700 text-white">
                    Ver
                  </button>
                  <button @click="reimprimirActa(a)"
                    class="px-2 py-1 text-xs rounded bg-blue-600 hover:bg-blue-700 text-white">
                    Reimprimir
                  </button>
                </div>
              </li>
            </ul>
          </div>
        </aside>
      </div>

      <!-- Modal Inventario (mejorado: tabla y filtros reducidos) -->
      <div v-if="showInventoryModal" class="fixed inset-0 z-50 flex items-start justify-center p-6" role="dialog"
        aria-modal="true" aria-label="Modal de Inventario">
        <div class="absolute inset-0 bg-black/40" @click="closeInventory"></div>

        <div class="relative w-full max-w-5xl bg-white dark:bg-gray-800 rounded-lg shadow-lg overflow-hidden">
          <header class="p-4 border-b dark:border-gray-700 flex items-center justify-between">
            <div class="flex items-center gap-3">
              <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Buscar en Inventario — {{
                proyecto.nombre }}</h3>
              <span v-if="inventoryLoading" class="text-sm text-gray-500 dark:text-gray-400">Cargando…</span>
            </div>
            <button @click="closeInventory"
              class="px-3 py-1 rounded bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-100">Cerrar</button>
          </header>

          <div class="p-4">
            <!-- filtros reducidos: q | solicitante | categoria | disponible -->
            <div class="grid grid-cols-12 gap-3 items-end mb-4">
              <div class="col-span-6">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Buscar</label>
                <input v-model="inventoryFilter.q" placeholder="Código, nombre, descripción, solicitante..."
                  class="w-full p-2 border rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
              </div>

              <div class="col-span-3">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Solicitado por</label>
                <select v-model="inventoryFilter.solicitado_por"
                  class="w-full p-2 border rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100">
                  <option value="">— Todos —</option>
                  <option v-for="s in inventorySolicitantes" :key="s" :value="s">{{ s }}</option>
                </select>
              </div>

              <div class="col-span-2">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Categoría</label>
                <select v-model="inventoryFilter.categoria"
                  class="w-full p-2 border rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100">
                  <option value="">— Todas —</option>
                  <option v-for="c in inventoryCategorias" :key="c" :value="c">{{ c }}</option>
                </select>
              </div>

              <div class="col-span-1">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Disponible</label>
                <input type="checkbox" v-model="inventoryFilter.onlyAvailable" class="mt-2" />
              </div>

              <!-- 🆕 Filtro por fechas -->
              <div class="col-span-3 flex gap-2">
                <div class="flex-1">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Desde</label>
                  <input type="date" v-model="inventoryFilter.fecha_desde"
                    class="w-full p-2 border rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                </div>
                <div class="flex-1">
                  <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">Hasta</label>
                  <input type="date" v-model="inventoryFilter.fecha_hasta"
                    class="w-full p-2 border rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100" />
                </div>
              </div>
            </div>



            <div v-if="inventoryError" class="text-sm text-red-600 mb-2">{{ inventoryError }}</div>
            <div v-if="inventoryLoading" class="text-sm  mb-2 text-gray-700 dark:text-gray-300">Cargando inventario…
            </div>

            <!-- tabla -->
            <div class="overflow-auto border rounded" style="max-height:420px;">
              <table class="min-w-full divide-y divide-gray-200 text-base">
                <thead class="bg-gray-50 dark:bg-gray-700">
                  <tr>
                    <th class="px-4 py-2 text-left">Producto</th>
                    <th class="px-4 py-2 text-left">Código</th>
                    <th class="px-4 py-2 text-left">UM</th>
                    <th class="px-4 py-2 text-left">Stock</th>
                    <th class="px-4 py-2 text-left">Solicitado por</th>
                    <th class="px-4 py-2 text-left">Categoría</th>
                    <th class="px-4 py-2 text-left">Fecha</th>
                    <th class="px-4 py-2 text-left">Acción</th>
                  </tr>
                </thead>

                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200">
                  <tr v-for="item in filteredInventory" :key="item.code || item.raw?.id"
                    class="hover:bg-gray-100 dark:hover:bg-gray-700">
                    <td class="px-4 py-3 align-top text-sm font-medium text-gray-900 dark:text-gray-100">
                      {{ item.producto || item.descripcion || '—' }}
                    </td>

                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.code || item.raw?.id || '—' }}
                    </td>

                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.um || '—' }}
                    </td>

                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.stock ?? '—' }}
                    </td>

                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.solicitado_por || '—' }}
                    </td>

                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.categoria || '—' }}
                    </td>

                    <!-- 🔹 Nueva celda de Fecha -->
                    <td class="px-4 py-3 align-top text-sm text-gray-700 dark:text-gray-300">
                      {{ item.fecha ? (new Date(item.fecha).toLocaleDateString()) : '—' }}
                    </td>


                    <td class="px-4 py-3 align-top">
                      <button @click="selectInventoryProduct(item)"
                        class="px-3 py-1 bg-green-600 hover:bg-green-700 text-white rounded text-sm">
                        Seleccionar
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>

            </div>

            <div v-if="!inventoryLoading && filteredInventory.length === 0"
              class="p-4 text-sm text-gray-500 dark:text-gray-400 border rounded bg-gray-50 dark:bg-gray-800 mt-3">No
              hay coincidencias en el inventario.</div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
