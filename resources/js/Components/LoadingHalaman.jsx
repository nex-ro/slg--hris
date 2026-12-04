import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';

/**
 * Loading saat pindah halaman. Dipasang sekali di app.jsx, di luar halaman,
 * agar tetap tampil dari layout mana pun (termasuk dashboard).
 */
export default function LoadingHalaman() {
    const [tampil, setTampil] = useState(false);

    useEffect(() => {
        const mulai = router.on('start', (event) => {
            if (!event.detail.visit.prefetch) setTampil(true);
        });
        const selesai = router.on('finish', () => setTampil(false));

        return () => {
            mulai();
            selesai();
        };
    }, []);

    if (!tampil) return null;

    return (
        <div role="status" aria-live="polite" className="fixed inset-0 bg-black bg-opacity-50 z-[99999] flex items-center justify-center">
            <div className="bg-white rounded-2xl p-8 shadow-2xl flex flex-col items-center space-y-4">
                <div className="relative">
                    <div className="w-20 h-20 border-4 border-blue-200 rounded-full" />
                    <div className="w-20 h-20 border-4 border-blue-600 rounded-full border-t-transparent animate-spin absolute top-0 left-0" />
                </div>
                <div className="text-center">
                    <p className="text-lg font-semibold text-gray-800 mb-1">Loading</p>
                    <p className="text-sm text-gray-600">Mohon tunggu sebentar...</p>
                </div>
            </div>
        </div>
    );
}
