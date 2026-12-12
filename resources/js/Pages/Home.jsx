import { Link } from '@inertiajs/react';

/**
 * Halaman pembuka: menjelaskan alur singkat dan mengarahkan ke pengisian profil.
 */
export default function Home() {
    return (
        <main className="mx-auto flex min-h-screen max-w-2xl flex-col justify-center gap-6 px-6 py-12">
            <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-emerald-600">
                    Tugas Akhir · Teknik Informatika
                </p>
                <h1 className="mt-2 text-3xl font-semibold text-slate-900">
                    Chatbot rekomendasi menu berdasarkan kebutuhan energi
                </h1>
                <p className="mt-3 text-slate-600">
                    Menu harian disusun dari 200 bahan pangan terkurasi TKPI 2020. Target energi
                    dihitung dengan persamaan Mifflin-St Jeor, lalu model bahasa memilih bahan dari
                    kandidat yang disediakan sistem.
                </p>
            </div>

            <ol className="space-y-2 text-sm text-slate-600">
                <li>1. Isi usia, jenis kelamin, berat, tinggi, dan tingkat aktivitas.</li>
                <li>2. Sistem menghitung BMR dan target TDEE harian Anda.</li>
                <li>3. Minta rekomendasi menu pagi, siang, dan malam.</li>
            </ol>

            <div className="flex flex-wrap gap-3">
                <Link
                    href="/profile"
                    className="rounded-md bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700"
                >
                    Mulai isi profil
                </Link>
                <Link
                    href="/chat"
                    className="rounded-md border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                >
                    Buka chatbot
                </Link>
            </div>
        </main>
    );
}
