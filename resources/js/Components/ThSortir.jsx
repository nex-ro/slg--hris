import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';

export default function ThSortir({ kolom, urut, onSortir, children, className = 'px-6 py-3 text-xs font-medium text-gray-700' }) {
  const arah = urut?.key === kolom ? urut.arah : null;
  const Ikon = arah === 'asc' ? ArrowUp : arah === 'desc' ? ArrowDown : ArrowUpDown;

  return (
    <th
      aria-sort={arah === 'asc' ? 'ascending' : arah === 'desc' ? 'descending' : 'none'}
      className={`text-left uppercase tracking-wider ${className}`}
    >
      <button type="button" onClick={() => onSortir(kolom)} className="inline-flex items-center gap-1.5 uppercase tracking-wider font-medium hover:text-blue-600">
        {children}
        <Ikon className={`w-3.5 h-3.5 ${arah ? 'text-blue-600' : 'text-gray-400'}`} />
      </button>
    </th>
  );
}
