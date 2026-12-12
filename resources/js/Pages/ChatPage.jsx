import { Link, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import AppLayout from '../Layouts/AppLayout';
import MenuCard from '../Components/MenuCard';

/**
 * Halaman UI-02 Prototipe 1: jendela percakapan dan kartu menu.
 */
export default function ChatPage({ hasProfile, sessionTitle, messages }) {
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
                <>
                    <div className="space-y-4">
                        {messages.length === 0 && (
                            <div className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
                                Belum ada percakapan. Coba minta menu harian sesuai target energi Anda.
                            </div>
                        )}

                        {messages.map((message) =>
                            message.role === 'user' ? (
                                <div key={message.id} className="flex justify-end">
                                    <p className="max-w-[85%] rounded-2xl rounded-br-sm bg-emerald-600 px-4 py-2 text-sm text-white">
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
                                Menyusun menu dari kandidat pangan TKPI…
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
                                className="flex-1 resize-none rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200"
                            />
                            <button
                                type="submit"
                                disabled={processing || data.message.trim() === ''}
                                className="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                Kirim
                            </button>
                        </div>
                    </form>
                </>
            )}
        </AppLayout>
    );
}
