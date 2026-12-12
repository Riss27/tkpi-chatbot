const LABELS = {
    pagi: 'Makan pagi',
    siang: 'Makan siang',
    malam: 'Makan malam',
};

/**
 * Satu kelompok waktu makan: daftar bahan, gramasi, dan energi per bahan.
 */
export default function MealTimeGroup({ meal }) {
    const total = meal.items.reduce((sum, item) => sum + item.energy_kcal, 0);

    return (
        <div className="rounded-lg border border-slate-200 bg-white p-3">
            <div className="flex items-baseline justify-between">
                <h4 className="text-sm font-semibold text-slate-800">{LABELS[meal.meal_time]}</h4>
                <span className="text-xs text-slate-500">
                    {total.toLocaleString('id-ID', { maximumFractionDigits: 2 })} kkal
                </span>
            </div>

            <ul className="mt-2 space-y-1 text-sm">
                {meal.items.map((item, index) => (
                    <li key={`${meal.meal_time}-${index}`} className="flex justify-between gap-3">
                        <span className="text-slate-700">
                            {item.food_name}{' '}
                            <span className="text-xs text-slate-400">{item.portion_gram} g</span>
                        </span>
                        <span className="shrink-0 text-slate-600">
                            {item.energy_kcal.toLocaleString('id-ID', {
                                maximumFractionDigits: 2,
                            })}{' '}
                            kkal
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
