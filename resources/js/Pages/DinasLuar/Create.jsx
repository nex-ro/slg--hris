import React, { useEffect, useState } from 'react';
import { Head, usePage, router, Link } from '@inertiajs/react';
import LayoutTemplate from '@/Layouts/LayoutTemplate';
import {
  Check, ArrowLeft, LogIn, PhoneCall, HelpCircle,
  AlertCircle, ChevronDown, CheckCircle2, RotateCcw
} from 'lucide-react';
import { toast, ToastContainer } from 'react-toastify';
import 'react-toastify/dist/ReactToastify.css';

export default function CreatePengajuan({ atasanOptions = [], defaultAtasanId = null, dariDivisiSendiri = false, direkturOptions = [], pemohonHead = false, punyaDivisiHead = false }) {
  const { auth = {} } = usePage().props;
  const currentUser = auth.user || null;
  const isLoggedIn = !!currentUser;

  const defaultJabatan = currentUser?.jabatan && ['Staff', 'Manager', 'Head'].includes(currentUser.jabatan)
    ? currentUser.jabatan
    : 'Staff';

  // Pengajuan Head: pemberi tugas Direktur. Selain itu Head, Manager & SPV divisi pemohon
  // (bawaan head divisi utama), atau semua bila divisinya tidak punya.
  const pilihanUntuk = (jabatan) => {
    const suratHead = pemohonHead || (jabatan === 'Head' && (!currentUser || punyaDivisiHead));
    const direktur = suratHead && direkturOptions.length > 0;
    const options = direktur ? direkturOptions : atasanOptions;
    const bawaan = direktur ? direkturOptions[0] : atasanOptions.find(a => a.id === defaultAtasanId);

    return {
      direktur,
      options,
      bawaan,
      nilai: { pemberi_tugas_id: bawaan ? String(bawaan.id) : '', pemberi_tugas: bawaan ? bawaan.name : '' },
    };
  };

  const [formData, setFormData] = useState({
    email: currentUser?.email || '',
    nama_lengkap: currentUser?.name || '',
    jabatan: defaultJabatan,
    ...pilihanUntuk(defaultJabatan).nilai,
    tanggal_berangkat: '',
    tanggal_kembali: '',
    tujuan: '',
    keperluan: '',
    transportasi: '',
    // Cash Advance
    ajukan_advance: false,
    panjar_nominal: '-',
    panjar_terbilang: '-',
    nama_rekening: '-',
    nomor_rekening: '-',
    nama_bank: '-',
  });

  const pilihan = pilihanUntuk(formData.jabatan);
  const pakaiPilihan = pilihan.options.length > 0;

  // Daftar berubah saat jabatan diganti: pilihan yang tidak lagi tersedia dikembalikan ke bawaan
  useEffect(() => {
    if (pakaiPilihan && !pilihan.options.some(a => String(a.id) === formData.pemberi_tugas_id)) {
      setFormData(prev => ({ ...prev, ...pilihan.nilai }));
    }
  }, [formData.jabatan, formData.pemberi_tugas_id]);

  // Halaman 2 (data Cash Advance) hanya ada bila pemohon mengajukannya
  const [halaman, setHalaman] = useState(1);
  const bukaHalaman = (nomor) => {
    setHalaman(nomor);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isSuccess, setIsSuccess] = useState(false);

  const handleInputChange = (e) => {
    const { name, value } = e.target;
    setFormData(prev => ({ ...prev, [name]: value }));
  };

  const handleAdvanceOptionChange = (value) => {
    if (value === 'ya') {
      setFormData(prev => ({
        ...prev,
        ajukan_advance: true,
        panjar_nominal: prev.panjar_nominal === '-' ? '' : prev.panjar_nominal,
        panjar_terbilang: prev.panjar_terbilang === '-' ? '' : prev.panjar_terbilang,
        nama_rekening: prev.nama_rekening === '-' ? '' : prev.nama_rekening,
        nomor_rekening: prev.nomor_rekening === '-' ? '' : prev.nomor_rekening,
        nama_bank: prev.nama_bank === '-' ? '' : prev.nama_bank,
      }));
    } else {
      setFormData(prev => ({
        ...prev,
        ajukan_advance: false,
        panjar_nominal: '-',
        panjar_terbilang: '-',
        nama_rekening: '-',
        nomor_rekening: '-',
        nama_bank: '-',
      }));
    }
  };

  const handleKeyDown = (e) => {
    // Pada mobile / desktop: jika tombol Enter ditekan pada input teks, tutup keyboard dan jangan submit form
    if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
      e.preventDefault();
      e.target.blur(); // Menyembunyikan keyboard di perangkat mobile (selesai)
    }
  };

  const handleSubmit = (e) => {
    e.preventDefault();

    if (pakaiPilihan && (!currentUser || formData.jabatan !== 'Head') && !formData.pemberi_tugas_id) {
      toast.warning('Pilih Pemberi Tugas (Atasan Langsung)!');
      return;
    }
    if (!currentUser && !formData.pemberi_tugas.trim()) {
      toast.warning('Pemberi Tugas (Atasan Langsung) wajib diisi!');
      return;
    }
    if (!formData.tanggal_berangkat) {
      toast.warning('Tanggal berangkat wajib diisi!');
      return;
    }
    if (!formData.tanggal_kembali) {
      toast.warning('Tanggal kembali wajib diisi!');
      return;
    }
    if (!formData.tujuan.trim()) {
      toast.warning('Tujuan perjalanan dinas wajib diisi!');
      return;
    }
    if (!formData.keperluan.trim()) {
      toast.warning('Keperluan perjalanan dinas wajib diisi!');
      return;
    }
    if (!formData.transportasi.trim()) {
      toast.warning('Transportasi perjalanan dinas wajib diisi!');
      return;
    }

    if (formData.ajukan_advance) {
      if (halaman === 1) {
        bukaHalaman(2);
        return;
      }
      const kosong = ['panjar_nominal', 'panjar_terbilang', 'nama_rekening', 'nomor_rekening', 'nama_bank']
        .some((f) => ['', '-'].includes(String(formData[f]).trim()));
      if (kosong) {
        toast.warning('Lengkapi semua data Cash Advance!');
        return;
      }
    }

    setIsSubmitting(true);

    router.post(route('dinas-luar.store'), {
      ...formData,
      tanggal_kembali: formData.tanggal_kembali,
      keterangan_kembali: null,
    }, {
      onSuccess: () => {
        setIsSubmitting(false);
        setIsSuccess(true);
        toast.success('Pengajuan Surat Perjalanan Dinas berhasil dikirim!');
        window.scrollTo({ top: 0, behavior: 'smooth' });
      },
      onError: (errs) => {
        setIsSubmitting(false);
        console.error(errs);
        // Buka halaman tempat isian yang ditolak server berada
        const diHalaman2 = /^(panjar_|nama_rekening|nomor_rekening|nama_bank)/.test(Object.keys(errs)[0] || '');
        bukaHalaman(diHalaman2 && formData.ajukan_advance ? 2 : 1);
        const msg = Object.values(errs)[0] || 'Gagal menyimpan pengajuan surat dinas.';
        toast.error(msg);
      }
    });
  };

  const handleReset = () => {
    setFormData({
      email: currentUser?.email || '',
      nama_lengkap: currentUser?.name || '',
      jabatan: defaultJabatan,
      ...pilihanUntuk(defaultJabatan).nilai,
      tanggal_berangkat: '',
      tanggal_kembali: '',
      tujuan: '',
      keperluan: '',
      transportasi: '',
      ajukan_advance: false,
      panjar_nominal: '-',
      panjar_terbilang: '-',
      nama_rekening: '-',
      nomor_rekening: '-',
      nama_bank: '-',
    });
    setHalaman(1);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const FormContent = (
    <div className="max-w-[640px] mx-auto space-y-3 sm:space-y-4 font-sans text-[#202124]">

      {/* Loading Overlay Menutup Halaman Saat Mengirim */}
      {isSubmitting && (
        <div className="fixed inset-0 bg-black/60 backdrop-blur-sm z-[99999] flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl p-6 sm:p-8 max-w-sm w-full shadow-2xl flex flex-col items-center text-center space-y-4 animate-in fade-in zoom-in-95 duration-200">
            <div className="relative">
              <div className="w-16 h-16 border-4 border-purple-200 rounded-full"></div>
              <div className="w-16 h-16 border-4 border-[#673ab7] rounded-full border-t-transparent animate-spin absolute top-0 left-0"></div>
            </div>
            <div>
              <h3 className="text-base font-bold text-gray-900">Mengirim Pengajuan SPD...</h3>
              <p className="text-xs text-gray-500 mt-1">Mohon tunggu sebentar, sistem sedang memproses pengajuan Anda ke HRD.</p>
            </div>
          </div>
        </div>
      )}

      {/* Top Header Card (Google Forms Style) */}
      <div className="bg-white rounded-lg border border-[#dadce0] overflow-hidden shadow-sm">
        {/* Google Form Accent Header Bar */}
        <div className="h-2.5 bg-[#673ab7] w-full" />

        <div className="p-6 sm:p-7 space-y-4">
          <div className="flex items-start justify-between gap-3">
            <div>
              <h1 className="text-2xl sm:text-[30px] font-normal text-[#202124] tracking-tight leading-tight">
                PENGAJUAN SURAT PERJALANAN DINAS 2025
              </h1>
              <p className="text-xs text-[#5f6368] mt-1 font-medium">
                Sawit Lestari Group &bull; Head Office
              </p>
            </div>
            {isLoggedIn ? (
              <Link
                href={route('dinas-luar.pengajuan')}
                className="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-[#1a73e8] hover:bg-[#e8f0fe] rounded transition-colors"
              >
                <ArrowLeft className="w-3.5 h-3.5" /> Riwayat
              </Link>
            ) : (
              <Link
                href="/login"
                className="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-[#1a73e8] hover:bg-[#e8f0fe] rounded transition-colors"
              >
                <LogIn className="w-3.5 h-3.5" /> Masuk Akun
              </Link>
            )}
          </div>

          <div className="text-xs sm:text-[13px] text-[#202124] leading-relaxed space-y-2 border-t border-[#e0e0e0] pt-4">
            <p>
              Form ini khusus digunakan oleh karyawan HO Sawit Lestari Group, untuk keperluan pengajuan surat perjalanan dinas.
            </p>
            <p>
              Karyawan yang hendak melakukan perjalanan dinas, wajib mengisi form pada link{' '}
              <a
                href="https://my.sawitlestarigroup.co.id/spd"
                className="font-bold text-[#1a73e8] hover:underline"
              >
                https://my.sawitlestarigroup.co.id/spd
              </a>
            </p>
            <p>
              Isi form sesuai pertanyaan atau sesuai contoh pengisian.
            </p>
            <p className="text-[#d93025] font-medium">
              Pengajuan surat perjalanan dinas selambatnya diajukan 3 (tiga) hari sebelum tanggal perjalanan dinas.
            </p>
            <p className="bg-[#f8f9fa] p-3 rounded border border-[#e0e0e0] text-[#3c4043]">
              Karyawan yang telah mengisi surat perjalanan dinas, segera menghubungi HRD atau melalui WhatsApp{' '}
              <a
                href="https://wa.me/6285891851186?text=Halo%20HRD%20Sawit%20Lestari%20Group,%20saya%20ingin%20konfirmasi%20pengajuan%20Surat%20Perjalanan%20Dinas%20(SPD)"
                target="_blank"
                rel="noreferrer"
                className="font-bold text-[#1a73e8] hover:underline inline-flex items-center gap-1"
              >
                <PhoneCall className="w-3 h-3 text-[#1e8e3e]" /> 0858-9185-1186
              </a>{' '}
              untuk konfirmasi dan selanjutnya dapat diajukan otorisasi ke pihak terkait. Nomor surat dibuat otomatis.
            </p>
          </div>

          {/* User Account Bar */}
          <div className="border-t border-[#e0e0e0] pt-3 flex flex-wrap items-center justify-between text-xs text-[#5f6368] gap-2">
            <div>
              {formData.email ? (
                <span>
                  <strong className="text-[#202124]">{formData.email}</strong>
                </span>
              ) : (
                <span>Belum login (Pengisian Terbuka / Publik)</span>
              )}
            </div>
            {isLoggedIn && (
              <span className="text-[#1a73e8] hover:underline cursor-pointer">
                {currentUser?.name}
              </span>
            )}
          </div>

          <div className="text-xs text-[#d93025] pt-1">
            * Menunjukkan pertanyaan yang wajib diisi
          </div>
        </div>
      </div>

      {isSuccess ? (
        /* Success Card (Google Form Submission Style) */
        <div className="bg-white rounded-lg border border-[#dadce0] p-7 shadow-sm space-y-4">
          <div className="h-2.5 bg-[#188038] -mt-7 -mx-7 mb-4 rounded-t-lg" />
          <h2 className="text-2xl font-normal text-[#202124]">
            PENGAJUAN SURAT PERJALANAN DINAS 2025
          </h2>
          <p className="text-sm text-[#202124] leading-relaxed">
            Tanggapan Anda telah berhasil direkam dan nomor surat dibuat otomatis (tercantum pada email salinan). Pengajuan Anda sedang menunggu persetujuan.
          </p>

          <div className="pt-4 border-t border-[#e0e0e0] space-y-2 text-xs text-[#5f6368]">
            <p><strong>Nama:</strong> {formData.nama_lengkap}</p>
            <p><strong>Tujuan:</strong> {formData.tujuan}</p>
            <p><strong>Tanggal Berangkat:</strong> {formData.tanggal_berangkat}</p>
          </div>

          <div className="pt-4 flex flex-wrap gap-4">
            <button
              onClick={() => {
                setIsSuccess(false);
                handleReset();
              }}
              className="text-xs sm:text-sm font-medium text-[#1a73e8] hover:underline"
            >
              Kirim tanggapan lain
            </button>
            {isLoggedIn && (
              <Link
                href={route('dinas-luar.pengajuan')}
                className="text-xs sm:text-sm font-medium text-[#1a73e8] hover:underline"
              >
                Lihat daftar riwayat saya
              </Link>
            )}
          </div>
        </div>
      ) : (
        /* Form Utama */
        <form onSubmit={handleSubmit} onKeyDown={handleKeyDown} className="space-y-3 sm:space-y-4">

          {halaman === 1 && (<>
          {/* Card: Email */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <label className="block text-sm sm:text-base font-normal text-[#202124]">
              Email <span className="text-[#d93025]">*</span>
            </label>
            <input
              type="email"
              name="email"
              required
              value={formData.email}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Nama Lengkap */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <label className="block text-sm sm:text-base font-normal text-[#202124]">
              Nama Lengkap ( Name ) <span className="text-[#d93025]">*</span>
            </label>
            <input
              type="text"
              name="nama_lengkap"
              required
              value={formData.nama_lengkap}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Jabatan (Pilihan: Staff, Manager, Head) */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Jabatan ( Position ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Pilih salah satu jabatan:
              </p>
            </div>

            <div className="space-y-3 pt-1">
              {['Staff', 'Manager', 'Head'].map((opt) => (
                <label
                  key={opt}
                  className="flex items-center gap-3 cursor-pointer group select-none"
                >
                  <input
                    type="radio"
                    name="jabatan"
                    value={opt}
                    checked={formData.jabatan === opt}
                    onChange={handleInputChange}
                    className="w-4 h-4 text-[#673ab7] focus:ring-[#673ab7] border-[#70757a] cursor-pointer"
                  />
                  <span className="text-sm text-[#202124] group-hover:text-[#673ab7] transition-colors">
                    {opt}
                  </span>
                </label>
              ))}
            </div>
          </div>

          {/* Card: Pemberi Tugas */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Pemberi Tugas (Atasan Langsung){!currentUser && <span className="text-[#d93025]"> *</span>}
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                {pilihan.direktur
                  ? 'Pengajuan Head: pemberi tugas adalah Direktur.'
                  : dariDivisiSendiri
                  ? 'Head, Manager, atau SPV divisi Anda. Yang dipilih meng-ACC pertama.'
                  : pakaiPilihan
                    ? 'Pilih Head, Manager, atau SPV yang menugaskan.'
                    : 'Belum ada Head, Manager, atau SPV terdaftar. Ketik nama lengkap atasan.'}
              </p>
            </div>
            {pakaiPilihan ? (
              <select
                value={formData.pemberi_tugas_id}
                onChange={(e) => {
                  const matched = pilihan.options.find(a => String(a.id) === e.target.value);
                  setFormData(prev => ({
                    ...prev,
                    pemberi_tugas_id: e.target.value,
                    pemberi_tugas: matched ? matched.name : '',
                  }));
                }}
                className="w-full text-sm border border-[#dadce0] rounded-lg px-3 py-2 text-[#202124] focus:ring-2 focus:ring-[#673ab7] focus:border-[#673ab7] bg-white"
              >
                {!pilihan.bawaan && <option value="">-- Pilih Head / Manager / SPV --</option>}
                {pilihan.options.map(a => (
                  <option key={a.id} value={a.id}>{a.name} - {a.peran}</option>
                ))}
              </select>
            ) : (
              <input
                type="text"
                name="pemberi_tugas"
                value={formData.pemberi_tugas}
                onChange={(e) => {
                  const val = e.target.value;
                  setFormData(prev => ({ ...prev, pemberi_tugas: val, pemberi_tugas_id: '' }));
                }}
                placeholder="Nama lengkap atasan..."
                className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
              />
            )}
          </div>

          {/* Card: Tanggal Berangkat */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Tanggal Berangkat ( Departure Date ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : 02 Januari 2025
              </p>
            </div>
            <div className="sm:max-w-xs">
              <input
                type="date"
                name="tanggal_berangkat"
                required
                value={formData.tanggal_berangkat}
                onChange={handleInputChange}
                className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
              />
            </div>
          </div>

          {/* Card: Tanggal Kembali */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Tanggal Kembali ( Return Date ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : 05 Januari 2025
              </p>
            </div>
            <div className="sm:max-w-xs">
              <input
                type="date"
                name="tanggal_kembali"
                required
                value={formData.tanggal_kembali}
                onChange={handleInputChange}
                className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
              />
            </div>
          </div>

          {/* Card: Tujuan */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Tujuan ( Destination ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : BSL1 dan BSL2
              </p>
            </div>
            <input
              type="text"
              name="tujuan"
              required
              value={formData.tujuan}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Keperluan */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Keperluan ( Duty Purposes ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : Internal Audit
              </p>
            </div>
            <textarea
              name="keperluan"
              required
              rows={2}
              value={formData.keperluan}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent resize-y"
            />
          </div>

          {/* Card: Transportasi */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Transportasi ( Transportation ) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : Pesawat
              </p>
            </div>
            <input
              type="text"
              name="transportasi"
              required
              value={formData.transportasi}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Section Banner: Cash Advance */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-2">
            <h2 className="text-base sm:text-lg font-medium text-[#202124]">
              Pengajuan Advance Perjalanan Dinas ( Cash Advance )
            </h2>
            <p className="text-xs sm:text-[13px] text-[#5f6368] leading-relaxed">
              Pilih &quot;Ya&quot; untuk mengisi data Cash Advance di halaman 2. Jika tidak, formulir bisa langsung dikirim.
            </p>

            <div className="pt-3 border-t border-[#e0e0e0] flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6">
              <label className="flex items-center gap-2 cursor-pointer select-none text-xs font-medium text-[#202124]">
                <input
                  type="radio"
                  name="advance_option"
                  value="tidak"
                  checked={!formData.ajukan_advance}
                  onChange={() => handleAdvanceOptionChange('tidak')}
                  className="w-4 h-4 text-[#673ab7] focus:ring-[#673ab7] border-[#70757a]"
                />
                Tidak Mengajukan Cash Advance
              </label>

              <label className="flex items-center gap-2 cursor-pointer select-none text-xs font-medium text-[#202124]">
                <input
                  type="radio"
                  name="advance_option"
                  value="ya"
                  checked={formData.ajukan_advance}
                  onChange={() => handleAdvanceOptionChange('ya')}
                  className="w-4 h-4 text-[#673ab7] focus:ring-[#673ab7] border-[#70757a]"
                />
                Ya, Mengajukan Cash Advance
              </label>
            </div>
          </div>

          </>)}

          {halaman === 2 && (<>
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-2">
            <h2 className="text-base sm:text-lg font-medium text-[#202124]">
              Pengajuan Advance Perjalanan Dinas ( Cash Advance )
            </h2>
            <p className="text-xs sm:text-[13px] text-[#5f6368] leading-relaxed">
              Isi data berikut sesuai contoh pengisian.
            </p>
          </div>

          {/* Card: Panjar Dinas (Nominal) */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Panjar Dinas (Nominal) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : 1.000.000
              </p>
            </div>
            <input
              type="text"
              name="panjar_nominal"
              required
              value={formData.panjar_nominal}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Panjar Dinas (Terbilang) */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Panjar Dinas (Terbilang) <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                Contoh Pengisian : Satu Juta Rupiah
              </p>
            </div>
            <input
              type="text"
              name="panjar_terbilang"
              required
              value={formData.panjar_terbilang}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Nama Rekening */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Nama Rekening <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                *isi kan Nama Lengkap penerima Cash Advance, sesuai rekening penerima
              </p>
            </div>
            <input
              type="text"
              name="nama_rekening"
              required
              value={formData.nama_rekening}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Nomor Rekening */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Nomor Rekening <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                *isi kan Nomor Rekening penerima Cash Advance, sesuai rekening penerima
              </p>
            </div>
            <input
              type="text"
              name="nomor_rekening"
              required
              value={formData.nomor_rekening}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          {/* Card: Nama Bank */}
          <div className="bg-white rounded-lg border border-[#dadce0] p-6 shadow-sm space-y-3 transition-colors focus-within:border-[#673ab7]">
            <div>
              <label className="block text-sm sm:text-base font-normal text-[#202124]">
                Nama Bank <span className="text-[#d93025]">*</span>
              </label>
              <p className="text-xs text-[#5f6368] mt-1">
                *isi kan Bank penerima Cash Advance, sesuai rekening penerima
              </p>
            </div>
            <input
              type="text"
              name="nama_bank"
              required
              value={formData.nama_bank}
              onChange={handleInputChange}
              placeholder="Jawaban Anda"
              className="w-full text-sm border-0 border-b border-[#dadce0] pb-2 px-0 text-[#202124] placeholder-[#70757a] focus:ring-0 focus:border-[#673ab7] transition-all bg-transparent"
            />
          </div>

          </>)}

          {/* Action Buttons (Google Form Style) */}
          <div className="flex items-center justify-between pt-2 pb-6">
            <div className="flex items-center gap-3">
              {halaman === 2 && (
                <button
                  type="button"
                  onClick={() => bukaHalaman(1)}
                  disabled={isSubmitting}
                  className="px-5 py-2 bg-white border border-[#dadce0] text-[#673ab7] text-sm font-medium rounded hover:bg-[#f8f9fa] transition-all disabled:opacity-50"
                >
                  Kembali
                </button>
              )}
              <button
                type="submit"
                disabled={isSubmitting}
                className="px-6 py-2 bg-[#673ab7] hover:bg-[#5b32a3] text-white text-sm font-medium rounded shadow hover:shadow-md transition-all active:scale-[0.98] disabled:opacity-50"
              >
                {isSubmitting ? 'Mengirim...' : formData.ajukan_advance && halaman === 1 ? 'Berikutnya' : 'Kirim'}
              </button>
              {formData.ajukan_advance && (
                <span className="text-xs text-[#5f6368]">Halaman {halaman} dari 2</span>
              )}
            </div>

            <button
              type="button"
              onClick={handleReset}
              className="text-xs sm:text-sm text-[#1a73e8] hover:underline font-medium px-2 py-1"
            >
              Kosongkan formulir
            </button>
          </div>

        </form>
      )}

      {/* Footer Hak Cipta */}
      <div className="text-center text-xs text-[#70757a] py-6 space-y-1">
        <p>Formulir ini dibuat di dalam Sistem HRIS Sawit Lestari Group.</p>
        <p className="text-[11px] text-[#9aa0a6]">&copy; {new Date().getFullYear()} Sawit Lestari Group</p>
      </div>
    </div>
  );

  // Jika sedang login, gunakan wrapper dashboard HRIS
  if (isLoggedIn) {
    return (
      <LayoutTemplate>
        <Head title="Pengajuan Surat Perjalanan Dinas 2025" />
        <ToastContainer position="top-right" autoClose={3000} />
        <div className="p-3 sm:p-6 lg:p-8 bg-[#f0ebf8]/40 min-h-screen">
          {FormContent}
        </div>
      </LayoutTemplate>
    );
  }

  // Tampilan Publik
  return (
    <div className="min-h-screen bg-[#ede7f6]/40 py-6 sm:py-10 px-3 sm:px-4">
      <Head title="PENGAJUAN SURAT PERJALANAN DINAS 2025" />
      <ToastContainer position="top-right" autoClose={3000} />
      {FormContent}
    </div>
  );
}
