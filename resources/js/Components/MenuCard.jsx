import ComplianceBadge from './ComplianceBadge';
import MealTimeGroup from './MealTimeGroup';

const ORDER = ['pagi', 'siang', 'malam'];

/**
 * Kartu menu harian: total energi, selisih terhadap TDEE, CCR, dan rincian
 * tiga waktu makan.
 *
 * Catatan Prototipe 1: semua angka berasal dari estimasi model, jadi seluruh
 * kartu diberi label "belum tervalidasi" sampai hitung ulang TKPI tersedia.
 */
export default function MenuCard({ recommendation }) {
    const format = (value) =>
        Math.abs(value).toLocaleString('id-ID', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });

    const meals = ORDER.map((time) => recommendation.meals.find((meal) => meal.meal_time === time)).filter(
        Boolean,
    );

    const diffSign = recommendation.energy_diff_kcal >= 0 ? '+' : '−';

    return (
        <section className="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <header className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-slate-800">Rekomendasi menu harian</h3>
                <ComplianceBadge tentative isCompliant={recommendation.is_compliant} />
            </header>

            <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                <div className="rounded-lg bg-white p-3">
                    <dt className="text-xs text-slate-500">Target TDEE</dt>
                    <dd className="font-semibold text-slate-800">{format(recommendation.target_tdee_kcal)} kkal</dd>
                </div>
                <div className="rounded-lg bg-white p-3">
                    <dt className="text-xs text-slate-500">Total menu</dt>
                    <dd className="font-semibold text-slate-800">{format(recommendation.total_energy_kcal)} kkal</dd>
                </div>
                <div className="rounded-lg bg-white p-3">
                    <dt className="text-xs text-slate-500">Selisih / CCR</dt>
                    <dd className="font-semibold text-slate-800">
                        {diffSign} {format(recommendation.energy_diff_kcal)} kkal ·{' '}
                        {recommendation.ccr_percent.toFixed(2)}%
                    </dd>
                </div>
            </dl>

            <div className="mt-3 grid gap-3 sm:grid-cols-3">
                {meals.map((meal) => (
                    <MealTimeGroup key={meal.meal_time} meal={meal} />
                ))}
            </div>

            <p className="mt-3 text-xs text-slate-500">
                Angka energi pada Prototipe 1 masih estimasi model dan belum dihitung ulang dari data TKPI.
                Total serta persentase di atas bersifat indikatif.
            </p>
        </section>
    );
}
