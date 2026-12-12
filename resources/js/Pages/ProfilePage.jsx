import AppLayout from '../Layouts/AppLayout';
import ProfileForm from '../Components/ProfileForm';
import TdeeSummaryCard from '../Components/TdeeSummaryCard';

/**
 * Halaman UI-01: pengisian profil dan hasil perhitungan energi.
 */
export default function ProfilePage({ profile }) {
    return (
        <AppLayout title="Profil dan kebutuhan energi">
            <div className="space-y-5">
                {profile && <TdeeSummaryCard profile={profile} />}

                <section>
                    <h2 className="mb-2 text-sm font-semibold text-slate-700">Data antropometri</h2>
                    <p className="mb-3 text-sm text-slate-500">
                        Isi usia 19-64 tahun, berat 30-250 kg, dan tinggi 100-250 cm. Perhitungan BMR
                        dan TDEE dilakukan di server, bukan di browser.
                    </p>
                    <ProfileForm profile={profile} />
                </section>
            </div>
        </AppLayout>
    );
}
