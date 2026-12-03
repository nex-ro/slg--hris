import React, { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { AlertTriangle, CheckCircle2, HelpCircle, Info, XCircle } from 'lucide-react';

/**
 * Pengganti alert(), confirm(), dan prompt() bawaan browser, berbentuk toast di atas layar.
 * Enter = OK, Esc = batal/keluar.
 *
 *   if (!(await confirmToast('Hapus data ini?'))) return;
 *   await alertToast('Data tersimpan', 'success');
 *   const nama = await promptToast('Nama mesin', 'Lama'); // null jika dibatalkan
 */
const TYPES = {
  question: { icon: HelpCircle, color: 'text-blue-600', button: 'bg-blue-600 hover:bg-blue-700' },
  danger: { icon: AlertTriangle, color: 'text-red-600', button: 'bg-red-600 hover:bg-red-700' },
  success: { icon: CheckCircle2, color: 'text-emerald-600', button: 'bg-emerald-600 hover:bg-emerald-700' },
  error: { icon: XCircle, color: 'text-red-600', button: 'bg-red-600 hover:bg-red-700' },
  warning: { icon: AlertTriangle, color: 'text-amber-500', button: 'bg-amber-600 hover:bg-amber-700' },
  info: { icon: Info, color: 'text-blue-600', button: 'bg-blue-600 hover:bg-blue-700' },
};

let queue = Promise.resolve();

function DialogToast({ kind, message, type, defaultValue, onClose }) {
  const [value, setValue] = useState(defaultValue);
  const valueRef = useRef(value);
  valueRef.current = value;
  const okRef = useRef(null);
  const cancelRef = useRef(null);
  const inputRef = useRef(null);
  const { icon: Icon, color, button } = TYPES[type] || TYPES.question;

  const accept = () => onClose(kind === 'prompt' ? valueRef.current : true);
  const cancel = () => onClose(kind === 'prompt' ? null : false);

  useEffect(() => {
    const previous = document.activeElement;
    (inputRef.current || okRef.current)?.focus();
    inputRef.current?.select();

    // Fase capture: tombol tidak diteruskan ke form atau modal di belakangnya
    const onKeyDown = (e) => {
      if (e.key === 'Tab') return;
      if (e.key !== 'Enter' && e.key !== 'Escape') {
        if (e.target !== inputRef.current) e.stopImmediatePropagation();
        return;
      }
      e.preventDefault();
      e.stopImmediatePropagation();
      // Enter yang ditahan atau sedang dipakai keyboard IME tidak dihitung
      if (e.repeat || e.isComposing) return;
      if (e.key === 'Escape' || document.activeElement === cancelRef.current) cancel();
      else accept();
    };
    window.addEventListener('keydown', onKeyDown, true);

    return () => {
      window.removeEventListener('keydown', onKeyDown, true);
      previous?.focus?.();
    };
  }, []);

  return (
    <div className="fixed inset-0 z-[100000] flex items-start justify-center bg-black/30 p-4 pt-6">
      <div
        role="alertdialog"
        aria-modal="true"
        aria-label={message}
        className="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-gray-200 p-4"
      >
        <div className="flex gap-3">
          <Icon className={`w-6 h-6 shrink-0 ${color}`} />
          <div className="min-w-0 flex-1">
            <p className="text-sm text-gray-800 whitespace-pre-line break-words">{message}</p>
            {kind === 'prompt' && (
              <input
                ref={inputRef}
                value={value}
                onChange={(e) => setValue(e.target.value)}
                className="mt-2 w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              />
            )}
          </div>
        </div>
        <div className="mt-4 flex justify-end gap-2">
          {kind !== 'alert' && (
            <button
              ref={cancelRef}
              type="button"
              onClick={cancel}
              className="px-3.5 py-2 text-sm font-semibold text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50"
            >
              Batal <kbd className="ml-1 text-[10px] font-normal text-gray-400">Esc</kbd>
            </button>
          )}
          <button
            ref={okRef}
            type="button"
            onClick={accept}
            className={`px-3.5 py-2 text-sm font-semibold text-white rounded-lg ${button}`}
          >
            OK <kbd className="ml-1 text-[10px] font-normal opacity-75">Enter</kbd>
          </button>
        </div>
      </div>
    </div>
  );
}

// Dialog ditampilkan satu per satu sesuai urutan pemanggilan
function open(props) {
  const result = queue.then(() => new Promise((resolve) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    let done = false;

    const onClose = (answer) => {
      if (done) return;
      done = true;
      setTimeout(() => {
        root.unmount();
        host.remove();
        resolve(answer);
      }, 0);
    };

    root.render(<DialogToast {...props} onClose={onClose} />);
  }));
  queue = result;

  return result;
}

export const confirmToast = (message, type) => open({
  kind: 'confirm',
  message,
  type: type || (/hapus|kosongkan|batalkan/i.test(message) ? 'danger' : 'question'),
});

export const alertToast = (message, type = 'info') => open({ kind: 'alert', message, type });

export const promptToast = (message, defaultValue = '') => open({
  kind: 'prompt', message, type: 'question', defaultValue,
});
