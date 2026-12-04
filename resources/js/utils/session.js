import axios from 'axios';
import { router } from '@inertiajs/react';
import { confirmToast } from './dialog';

/**
 * Mencegah error 419 (token keamanan kedaluwarsa):
 * 1. Saat tab dibuka lagi (mis. komputer bangun dari sleep), sesi & token dicek ulang.
 * 2. Token di <meta> ikut diperbarui setiap pindah halaman.
 * 3. Bila tetap kena 419, token diambil ulang lalu permintaan dikirim ulang sekali.
 * 4. Bila sesi sudah benar-benar habis, user diberi tahu untuk login lagi.
 */
const fetchAsli = window.fetch.bind(window);
let userId = null; // user pemilik halaman ini; null = belum login
let pingTerakhir = Date.now();
let sedangBertanya = false;
let sudahDiberitahu = false;

function pasangToken(token) {
  if (token) document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
}

function catatHalaman(page) {
  if (!page?.props) return;
  userId = page.props.auth?.user?.id ?? null;
  pasangToken(page.props.csrf_token);
}

async function segarkan() {
  pingTerakhir = Date.now();
  try {
    const res = await fetchAsli('/csrf-token', {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      cache: 'no-store',
    });
    if (!res.ok) return null;
    const sesi = await res.json();
    pasangToken(sesi.token);
    return sesi;
  } catch {
    return null; // sedang offline
  }
}

async function tanya(pesan, tujuan) {
  if (sedangBertanya) return;
  sedangBertanya = true;
  const ya = await confirmToast(pesan, 'warning');
  sedangBertanya = false;
  if (ya) tujuan();
}

/** true bila sesi masih milik user yang sama, sehingga aman melanjutkan. */
function sesiCocok(sesi) {
  if (userId === null || sesi.user === userId) {
    sudahDiberitahu = false;
    return true;
  }

  sudahDiberitahu = true;
  if (sesi.user === null) {
    tanya(
      'Sesi login Anda sudah berakhir.\nTekan OK untuk login lagi.\nJika ada isian yang belum tersimpan, tekan Batal, login di tab baru, lalu simpan lagi di sini.',
      () => window.location.assign('/login'),
    );
  } else {
    tanya('Akun yang login di browser ini sudah berganti. Tekan OK untuk memuat ulang halaman.', () => window.location.reload());
  }
  return false;
}

/** Ganti _token lama yang ikut dikirim di dalam isi permintaan. */
function gantiTokenIsi(body, token) {
  if (typeof FormData !== 'undefined' && body instanceof FormData) {
    if (body.has('_token')) body.set('_token', token);
    return body;
  }
  if (body instanceof URLSearchParams) {
    if (body.has('_token')) body.set('_token', token);
    return body;
  }
  if (typeof body === 'string' && body.includes('"_token"')) {
    try {
      return JSON.stringify({ ...JSON.parse(body), _token: token });
    } catch {
      return body;
    }
  }
  return body;
}

const satuAsal = (url) => new URL(url, window.location.href).origin === window.location.origin;

async function fetchAman(input, init = {}) {
  const salinan = input instanceof Request ? input.clone() : null;
  const res = await fetchAsli(input, init);
  if (res.status !== 419 || !satuAsal(salinan ? salinan.url : input)) return res;

  const sesi = await segarkan();
  if (!sesi || !sesiCocok(sesi)) return res;

  const headers = new Headers(init.headers || salinan?.headers || {});
  headers.delete('X-XSRF-TOKEN');
  headers.set('X-CSRF-TOKEN', sesi.token);

  return fetchAsli(salinan || input, { ...init, headers, body: gantiTokenIsi(init.body, sesi.token) });
}

export function jagaSesi(halamanAwal) {
  catatHalaman(halamanAwal);
  window.fetch = fetchAman;

  // Dipakai juga oleh Inertia (useForm, router.post, dst.)
  axios.interceptors.response.use(undefined, async (error) => {
    const { config, response } = error;
    if (response?.status !== 419 || !config || config.sudahDiulang) throw error;

    const sesi = await segarkan();
    if (!sesi || !sesiCocok(sesi)) throw error;

    config.sudahDiulang = true;
    config.headers.delete('X-XSRF-TOKEN');
    config.headers.set('X-CSRF-TOKEN', sesi.token);
    config.data = gantiTokenIsi(config.data, sesi.token);
    return axios(config);
  });

  router.on('navigate', (e) => catatHalaman(e.detail.page));
  router.on('success', (e) => catatHalaman(e.detail.page));
  // Jangan tampilkan halaman "419 Page Expired"
  router.on('invalid', (e) => {
    if (e.detail.response?.status === 419) e.preventDefault();
  });

  const ping = async () => {
    if (userId === null || sudahDiberitahu) return;
    const sesi = await segarkan();
    if (sesi) sesiCocok(sesi);
  };

  // Komputer bangun dari sleep atau tab dibuka lagi
  const saatKembali = () => {
    if (document.visibilityState !== 'visible' || Date.now() - pingTerakhir < 60 * 1000) return;
    sudahDiberitahu = false;
    ping();
  };
  document.addEventListener('visibilitychange', saatKembali);
  window.addEventListener('focus', saatKembali);
  window.addEventListener('online', saatKembali);
}
