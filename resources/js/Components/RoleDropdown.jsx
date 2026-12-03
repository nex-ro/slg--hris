import React, { useEffect, useRef, useState } from 'react';
import { Check, ChevronDown } from 'lucide-react';

const LABELS = { hrd: 'HRD', it: 'IT' };

/** Dropdown pilihan role dengan centang; boleh lebih dari satu. */
export default function RoleDropdown({ options = [], selected = [], primary = '', onToggle }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    const listRef = useRef(null);

    useEffect(() => {
        if (!open) return undefined;
        listRef.current?.scrollIntoView({ block: 'nearest' });
        const handleOutside = (e) => {
            if (ref.current && !ref.current.contains(e.target)) setOpen(false);
        };
        const handleEscape = (e) => {
            if (e.key === 'Escape') setOpen(false);
        };
        document.addEventListener('mousedown', handleOutside);
        document.addEventListener('keydown', handleEscape);
        return () => {
            document.removeEventListener('mousedown', handleOutside);
            document.removeEventListener('keydown', handleEscape);
        };
    }, [open]);

    return (
        <div ref={ref} className="relative">
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-haspopup="listbox"
                aria-expanded={open}
                className="w-full min-h-[42px] flex items-center justify-between gap-2 px-3 py-2 text-sm text-left bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
                <span className="flex flex-wrap gap-1.5">
                    {selected.length === 0 && <span className="text-gray-400">-- Pilih Role --</span>}
                    {selected.map((name) => (
                        <span key={name} className="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 text-xs font-semibold capitalize">
                            {LABELS[name] || name}
                        </span>
                    ))}
                </span>
                <ChevronDown size={16} className={`shrink-0 text-gray-400 transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>

            {open && (
                <ul
                    ref={listRef}
                    role="listbox"
                    aria-multiselectable="true"
                    className="absolute z-20 mt-1 w-full max-h-60 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg py-1"
                >
                    {options.map((name) => {
                        const checked = selected.includes(name);
                        return (
                            <li key={name} role="option" aria-selected={checked}>
                                <button
                                    type="button"
                                    onClick={() => onToggle(name)}
                                    className="w-full flex items-center gap-3 px-3 py-2 text-sm text-left text-gray-700 hover:bg-gray-50"
                                >
                                    <span className={`flex items-center justify-center w-4 h-4 rounded border ${checked ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300'}`}>
                                        {checked && <Check size={12} strokeWidth={3} />}
                                    </span>
                                    <span className="flex-1 capitalize">{LABELS[name] || name}</span>
                                    {primary === name && <span className="text-xs text-gray-400">utama</span>}
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
