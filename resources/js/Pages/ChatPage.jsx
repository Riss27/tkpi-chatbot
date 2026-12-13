import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import AppLayout from '../Layouts/AppLayout';
import MenuCard from '../Components/MenuCard';

/**
 * Halaman UI-02: riwayat sesi (UC-04) dan jendela percakapan dengan kartu
 * menu tervalidasi (UC-02).
 */
export default function ChatPage({ hasProfile, sessionTitle, activeSessionId, sessions, messages }) {
    const { data, setData, post, processing, reset, errors } = useForm({ message: '' });
    const bottomRef = useRef(null);

    // Gulir ke pesan terakhir setiap kali daftar bertambah.
    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length, processing]);

    const submit = (event) => {
        event.preventDefault();
        post('/chat', {
            preserveScroll: true,
            onSuccess: () => reset('message'),
        });
    };

    return (
        <AppLayout title={sessionTitle ?? 'Chatbot rekomendasi menu'}>
            {!hasProfile ? (
                <section className="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                    <p className="font-medium">Profil belum diisi.</p>
                    <p className="mt-1">
                        Target energi harian dibutuhkan sebelum menu dapat disusun.
                    </p>
                    <Link
                        href="/profile"
                        className="mt-3 inline-block rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        Isi profil sekarang
                    </Link>
                </section>
            ) : (
                <div className="flex flex-col gap-4 md:flex-row md:items-start">
                    <aside className="w-full shrink-0 rounded-xl border border-slate-200 bg-white p-3 md:w-64">
                        <Link
                            href="/chat?baru=1"
                            className="block rounded-md bg-slate-900 px-3 py-2 text-center text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            + Percakapan Baru
                        </Link>

                        <p className="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Riwayat sesi
                        </p>

                        {sessions.length === 0 ? (
                            <p className="mt-2 text-xs text-slate-400">Belum ada sesi tersimpan.</p>
                        ) : (
                            <ul className="mt-2 space-y-1">
                                {sessions.map((session) => (
                                    <li key={session.id}>
                                        <Link
                                            href={`/chat/sesi/${session.id}`}
                                            className={
                                                'block rounded-md px-3 py-2 text-sm ' +
                                                (session.id === activeSessionId
                                                    ? 'bg-slate-100 font-medium text-slate-900'
                                                    : 'text-slate-600 hover:bg-slate-50')
                                            }
                                        >
                                            <span className="line-clamp-2">{session.title}</span>
                                            <span className="mt-0.5 block text-xs text-slate-400">
                                                {session.messages_count} pesan
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}

                        <Link
                            href="/profile"
                            className="mt-4 block text-xs font-medium text-slate-500 underline hover:text-slate-700"
                        >
                            Ubah profil
                        </Link>
                    </aside>

                    <section className="min-w-0 flex-1">
                        <div className="space-y-4">
                            {messages.length === 0 && (
                                <div className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
                                    Belum ada percakapan. Coba minta menu harian sesuai target energi Anda.
                                </div>
                            )}

                            {messages.map((message) =>
                                message.role === 'user' ? (
                                    <div key={message.id} className="flex justify-end">
                                        <p className="max-w-[85%] rounded-2xl rounded-br-sm bg-slate-900 px-4 py-2 text-sm text-white">
                                            {message.content}
                                        </p>
                                    </div>
                                ) : (
                                    <div key={message.id} className="flex justify-start">
                                        <div className="max-w-[95%] rounded-2xl rounded-bl-sm border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
                                            <p className="whitespace-pre-line">{message.content}</p>
                                            {message.recommendation && (
                                                <MenuCard recommendation={message.recommendation} />
                                            )}
                                        </div>
                                    </div>
                                ),
                            )}

                            {processing && (
                                <p className="text-sm text-slate-500" role="status">
                                    Menyusun menu dari kandidat pangan TKPI...
                                </p>
                            )}

                            <div ref={bottomRef} />
                        </div>

                        <form onSubmit={submit} className="mt-6 rounded-xl border border-slate-200 bg-white p-3">
                            {errors.message && (
                                <p className="mb-2 text-xs text-red-600" role="alert">
                                    {errors.message}
                                </p>
                            )}
                            <div className="flex items-end gap-2">
                                <label htmlFor="message" className="sr-only">
                                    Pesan
                                </label>
                                <textarea
                                    id="message"
                                    rows={2}
                                    maxLength={1000}
                                    value={data.message}
                                    onChange={(e) => setData('message', e.target.value)}
                                    placeholder="Contoh: buatkan menu satu hari sesuai target energi saya"
                                    className="flex-1 resize-none rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none focus:ring-2 focus:ring-slate-200"
                                />
                                <button
                                    type="submit"
                                    disabled={processing || data.message.trim() === ''}
                                    className="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    Kirim
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            )}
        </AppLayout>
    );
}
