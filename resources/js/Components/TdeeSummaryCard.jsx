import { Link } from '@inertiajs/react';

/**
 * Ringkasan hasil hitung backend: BMR, faktor PAL, dan TDEE.
 * Angka di sini berasal dari TdeeService, bukan dari model bahasa.
 */
export default function TdeeSummaryCard({ profile }) {
    if (!profile) {
        return null;
    }

    const rupiahFormat = (value) =>
        value.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const activityLabel = {
        light: 'Ringan',
        moderate: 'Sedang',
        heavy: 'Berat',
    }[profile.activity_level];

    return (
        <section className="rounded-xl border border-emerald-200 bg-emerald-50 p-5">
            <h2 className="text-sm font-semibold uppercase tracking-wide text-emerald-700">
                Hasil perhitungan energi
            </h2>

            <p className="mt-2 text-3xl font-semibold text-emerald-800">
                {rupiahFormat(profile.tdee_kcal)}{' '}
                <span className="text-base font-normal text-emerald-700">kkal / hari</span>
            </p>
            <p className="text-xs text-emerald-700">
                Target ini adalah TDEE murni (tanpa defisit atau surplus).
            </p>

            <dl className="mt-4 grid gap-2 text-sm text-emerald-900 sm:grid-cols-3">
                <div>
                    <dt className="text-xs text-emerald-700">BMR (Mifflin-St Jeor)</dt>
                    <dd className="font-medium">{rupiahFormat(profile.bmr_kcal)} kkal</dd>
                </div>
                <div>
                    <dt className="text-xs text-emerald-700">Faktor aktivitas (PAL)</dt>
                    <dd className="font-medium">{profile.pal_factor}</dd>
                </div>
                <div>
                    <dt className="text-xs text-emerald-700">Kategori aktivitas</dt>
                    <dd className="font-medium">{activityLabel}</dd>
                </div>
            </dl>

            <Link
                href="/chat"
                className="mt-4 inline-block rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
            >
                Minta rekomendasi menu
            </Link>
        </section>
    );
}
