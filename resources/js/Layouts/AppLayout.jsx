import { Link, usePage } from '@inertiajs/react';

/**
 * Kerangka halaman: sidebar ringkas (profil + target energi) dan area konten.
 * Di layar kecil sidebar berubah menjadi bar atas agar konten chat tetap lega.
 */
export default function AppLayout({ children, title }) {
    const { activeProfile, flash } = usePage().props;

    return (
        <div className="min-h-screen md:flex">
            <aside className="border-b border-slate-200 bg-white md:w-72 md:shrink-0 md:border-b-0 md:border-r">
                <div className="flex items-center justify-between gap-4 px-5 py-4 md:block md:py-6">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-emerald-600">
                            TKPI Chatbot
                        </p>
                        <p className="text-sm text-slate-500">Rekomendasi menu berbasis energi</p>
                    </div>

                    <nav className="flex gap-1 text-sm font-medium md:mt-6">
                        <Link
                            href="/profile"
                            className="rounded-md px-3 py-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                            Profil
                        </Link>
                        <Link
                            href="/chat"
                            className="rounded-md px-3 py-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                            Chatbot
                        </Link>
                    </nav>
                </div>

                {activeProfile && (
                    <div className="mx-5 mb-5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm md:mb-6">
                        <p className="font-medium text-slate-700">Target energi harian</p>
                        <p className="mt-1 text-2xl font-semibold text-emerald-700">
                            {activeProfile.tdee_kcal.toLocaleString('id-ID', {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2,
                            })}{' '}
                            <span className="text-sm font-normal text-slate-500">kkal</span>
                        </p>
                        <dl className="mt-3 space-y-1 text-xs text-slate-500">
                            <div className="flex justify-between">
                                <dt>BMR</dt>
                                <dd>{activeProfile.bmr_kcal.toFixed(2)} kkal</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt>Usia / tinggi</dt>
                                <dd>
                                    {activeProfile.age} th · {activeProfile.height_cm} cm
                                </dd>
                            </div>
                            <div className="flex justify-between">
                                <dt>Berat</dt>
                                <dd>{activeProfile.weight_kg} kg</dd>
                            </div>
                        </dl>
                    </div>
                )}
            </aside>

            <main className="flex-1 px-4 py-6 md:px-8 md:py-8">
                <div className="mx-auto w-full max-w-3xl">
                    {title && <h1 className="text-xl font-semibold text-slate-900">{title}</h1>}

                    {flash?.success && (
                        <p className="mt-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                            {flash.success}
                        </p>
                    )}
                    {flash?.error && (
                        <p className="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            {flash.error}
                        </p>
                    )}

                    <div className="mt-4">{children}</div>
                </div>
            </main>
        </div>
    );
}
