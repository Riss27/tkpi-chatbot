export default function Home({ appName }) {
    return (
        <main className="mx-auto max-w-xl p-6">
            <h1 className="text-2xl font-bold">{appName}</h1>
            <p className="mt-2 text-slate-600">
                Inertia + React + Tailwind berjalan.
            </p>
        </main>
    );
}
