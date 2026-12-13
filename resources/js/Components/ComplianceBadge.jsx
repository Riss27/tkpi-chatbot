/**
 * Penanda status kepatuhan energi sebuah paket menu.
 *
 * Prototipe 1 belum menghitung ulang energi dari TKPI, sehingga nilainya
 * selalu ditampilkan sebagai "belum tervalidasi". Pada Prototipe 2 badge ini
 * memakai is_compliant hasil MenuValidationService.
 */
export default function ComplianceBadge({ tentative = false, isCompliant = false }) {
    if (tentative) {
        return (
            <span
                className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600"
                title="Energi masih estimasi model, belum dihitung ulang dari data TKPI."
            >
                <span aria-hidden="true">●</span> Belum tervalidasi
            </span>
        );
    }

    return isCompliant ? (
        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-700">
            <span aria-hidden="true">●</span> Sesuai target
        </span>
    ) : (
        <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-700">
            <span aria-hidden="true">●</span> Di luar toleransi ±10%
        </span>
    );
}
