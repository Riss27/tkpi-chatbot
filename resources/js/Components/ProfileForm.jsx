import { useForm } from '@inertiajs/react';

/**
 * Formulir profil antropometri (UC-01) dengan validasi tampil inline.
 * Nilai awal diambil dari profil terakhir agar pengguna bisa memperbarui
 * sebagian data tanpa mengetik ulang semuanya.
 */
export default function ProfileForm({ profile }) {
    const { data, setData, post, processing, errors } = useForm({
        age: profile?.age ?? 25,
        gender: profile?.gender ?? 'male',
        weight_kg: profile?.weight_kg ?? 60,
        height_cm: profile?.height_cm ?? 165,
        activity_level: profile?.activity_level ?? 'light',
    });

    const submit = (event) => {
        event.preventDefault();
        post('/profile');
    };

    // Satu baris galat di bawah tiap field; pesannya dari StoreProfileRequest.
    const error = (field) =>
        errors[field] ? (
            <p className="mt-1 text-xs text-red-600" role="alert">
                {errors[field]}
            </p>
        ) : null;

    const inputClass =
        'mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200';

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <label htmlFor="age" className="text-sm font-medium text-slate-700">
                        Usia (tahun)
                    </label>
                    <input
                        id="age"
                        type="number"
                        min="19"
                        max="64"
                        value={data.age}
                        onChange={(e) => setData('age', e.target.value)}
                        className={inputClass}
                    />
                    {error('age')}
                </div>

                <div>
                    <label htmlFor="gender" className="text-sm font-medium text-slate-700">
                        Jenis kelamin
                    </label>
                    <select
                        id="gender"
                        value={data.gender}
                        onChange={(e) => setData('gender', e.target.value)}
                        className={inputClass}
                    >
                        <option value="male">Pria</option>
                        <option value="female">Wanita</option>
                    </select>
                    {error('gender')}
                </div>

                <div>
                    <label htmlFor="weight_kg" className="text-sm font-medium text-slate-700">
                        Berat badan (kg)
                    </label>
                    <input
                        id="weight_kg"
                        type="number"
                        step="0.01"
                        min="30"
                        max="250"
                        value={data.weight_kg}
                        onChange={(e) => setData('weight_kg', e.target.value)}
                        className={inputClass}
                    />
                    {error('weight_kg')}
                </div>

                <div>
                    <label htmlFor="height_cm" className="text-sm font-medium text-slate-700">
                        Tinggi badan (cm)
                    </label>
                    <input
                        id="height_cm"
                        type="number"
                        step="0.01"
                        min="100"
                        max="250"
                        value={data.height_cm}
                        onChange={(e) => setData('height_cm', e.target.value)}
                        className={inputClass}
                    />
                    {error('height_cm')}
                </div>
            </div>

            <div>
                <label htmlFor="activity_level" className="text-sm font-medium text-slate-700">
                    Tingkat aktivitas
                </label>
                <select
                    id="activity_level"
                    value={data.activity_level}
                    onChange={(e) => setData('activity_level', e.target.value)}
                    className={inputClass}
                >
                    <option value="light">Ringan (PAL 1,55)</option>
                    <option value="moderate">Sedang (PAL 1,85)</option>
                    <option value="heavy">Berat (PAL 2,20)</option>
                </select>
                {error('activity_level')}
            </div>

            <button
                type="submit"
                disabled={processing}
                className="w-full rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
            >
                {processing ? 'Menghitung…' : 'Hitung dan simpan profil'}
            </button>
        </form>
    );
}
