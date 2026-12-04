import { Check, X } from 'lucide-react';

const dasar = 'inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white rounded-lg shadow-sm whitespace-nowrap transition-colors disabled:opacity-50 disabled:cursor-not-allowed';

/** Tombol keputusan ACC yang dipakai di semua halaman persetujuan. */
export default function TombolAcc({ onSetuju, onTolak, disabled = false, className = '' }) {
  return (
    <div className={`flex items-center gap-2 ${className}`}>
      <button type="button" onClick={onSetuju} disabled={disabled} className={`${dasar} bg-green-600 hover:bg-green-700`}>
        <Check className="w-3.5 h-3.5" /> Setujui
      </button>
      <button type="button" onClick={onTolak} disabled={disabled} className={`${dasar} bg-red-600 hover:bg-red-700`}>
        <X className="w-3.5 h-3.5" /> Tolak
      </button>
    </div>
  );
}
