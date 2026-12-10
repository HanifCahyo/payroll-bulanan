import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    Clock3,
    FileSpreadsheet,
    FileText,
    Sparkles,
    UploadCloud,
} from 'lucide-react';
import type { FormEvent } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Input } from '@/components/ui/input';
import { FieldError } from '@/components/ui/field';
import { upload } from '@/routes/payroll';
import {
    detail as payrollDetail,
    index as payrollIndex,
} from '@/routes/payroll';
import {
    detail as jasaDetail,
    index as jasaIndex,
    upload as jasaUpload,
} from '@/routes/jasa-2026';
import { form as jasaUploadForm } from '@/routes/jasa-2026/upload';

type UploadProps = {
    type?: 'salary' | 'jasa_2026';
    recentImports?: Array<{
        id: number;
        period: string;
        file_name: string;
        employees_count?: number;
    }>;
};
type UploadForm = {
    type: 'salary' | 'jasa_2026';
    file: File | null;
    period: string;
    period_range: string;
    sheet_name: string;
};

export default function Upload({
    recentImports = [],
    type = 'salary',
}: UploadProps) {
    const isJasa = type === 'jasa_2026';
    const title = isJasa ? 'Jasa' : 'Payroll';
    const archiveUrl = isJasa ? jasaIndex.url() : payrollIndex.url();
    const { data, setData, post, processing, errors } = useForm<UploadForm>({
        type,
        file: null,
        period: '',
        period_range: '',
        sheet_name: '',
    });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(isJasa ? jasaUpload.url() : upload.url(), {
            forceFormData: true,
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="space-y-1">
                    <p className="text-xs font-medium tracking-[0.2em] text-emerald-600 uppercase">
                        Batch impor
                    </p>
                    <h2 className="text-xl font-semibold text-slate-900">
                        Upload {title}
                    </h2>
                </div>
            }
        >
            <Head title={`Upload ${title}`} />
            <div className="mx-auto max-w-6xl space-y-6">
                <section className="rounded-[2rem] border border-emerald-100 bg-white p-6 shadow-sm sm:p-8">
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-2xl space-y-3">
                            <div className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">
                                <UploadCloud className="size-3.5" />
                                File Excel Processor
                            </div>
                            <h1 className="mt-2 text-3xl font-semibold text-slate-900">
                                Unggah File Excel {title}
                            </h1>
                            <p className="text-sm leading-6 text-slate-500">
                                {isJasa
                                    ? 'Buat batch slip jasa dari file Excel, berisi masa kerja dan nominal jasa untuk setiap karyawan.'
                                    : 'Buat batch slip gaji bulanan dari satu file Excel. Data kehadiran, gaji, potongan, dan email karyawan akan diproses otomatis.'}
                            </p>
                        </div>
                        <Link
                            href={archiveUrl}
                            className="inline-flex items-center gap-2 rounded-2xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 transition hover:bg-emerald-100"
                        >
                            <Clock3 className="size-4" />
                            Riwayat {title}
                        </Link>
                    </div>
                </section>
                <nav
                    aria-label="Pilih jenis upload"
                    className="inline-flex rounded-2xl border border-emerald-100 bg-white p-1.5 shadow-sm"
                >
                    {[
                        {
                            label: 'Payroll',
                            href: upload.url(),
                            active: !isJasa,
                        },
                        {
                            label: 'Jasa',
                            href: jasaUploadForm.url(),
                            active: isJasa,
                        },
                    ].map((tab) => (
                        <Link
                            key={tab.label}
                            href={tab.href}
                            aria-current={tab.active ? 'page' : undefined}
                            className={`rounded-xl px-5 py-2.5 text-sm font-semibold transition ${
                                tab.active
                                    ? 'bg-emerald-600 text-white shadow-sm'
                                    : 'text-slate-600 hover:bg-emerald-50 hover:text-emerald-800'
                            }`}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </nav>
                <div className="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                    <section className="rounded-3xl border border-emerald-100 bg-white p-6 shadow-sm sm:p-8">
                        <div className="flex items-center justify-between border-b border-slate-100 pb-5">
                            <div>
                                <h2 className="text-lg font-semibold text-slate-900">
                                    Formulir Upload {title}
                                </h2>
                                <p className="text-sm text-slate-500">
                                    Isi periode dan unggah file Excel Anda.
                                </p>
                            </div>
                            <div className="grid size-10 place-items-center rounded-2xl bg-emerald-50 text-emerald-700">
                                <FileSpreadsheet className="size-5" />
                            </div>
                        </div>
                        <form onSubmit={submit} className="mt-6 space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="space-y-2 text-sm font-medium text-slate-700">
                                    Periode {title}
                                    <Input
                                        value={data.period}
                                        onChange={(event) =>
                                            setData(
                                                'period',
                                                event.target.value,
                                            )
                                        }
                                        placeholder={
                                            isJasa ? '2026' : 'APRIL 2026'
                                        }
                                        aria-invalid={!!errors.period}
                                    />
                                    {errors.period ? (
                                        <FieldError>{errors.period}</FieldError>
                                    ) : (
                                        <p className="text-xs font-normal text-slate-500">
                                            Contoh:{' '}
                                            {isJasa ? '2026' : 'APRIL 2026'}
                                        </p>
                                    )}
                                </label>
                                <label className="space-y-2 text-sm font-medium text-slate-700">
                                    Rentang Tanggal
                                    <Input
                                        value={data.period_range}
                                        onChange={(event) =>
                                            setData(
                                                'period_range',
                                                event.target.value,
                                            )
                                        }
                                        placeholder={
                                            isJasa
                                                ? '1 Januari - 10 Desember 2026'
                                                : '1 - 30 APRIL 2026'
                                        }
                                        aria-invalid={!!errors.period_range}
                                    />
                                    {errors.period_range ? (
                                        <FieldError>
                                            {errors.period_range}
                                        </FieldError>
                                    ) : (
                                        <p className="text-xs font-normal text-slate-500">
                                            Rentang waktu kerja
                                        </p>
                                    )}
                                </label>
                            </div>
                            <label className="space-y-2 text-sm font-medium text-slate-700">
                                Nama Sheet di Excel
                                <Input
                                    value={data.sheet_name}
                                    onChange={(event) =>
                                        setData(
                                            'sheet_name',
                                            event.target.value,
                                        )
                                    }
                                    placeholder={
                                        isJasa ? 'JASA' : 'GAJI BULANAN'
                                    }
                                    aria-invalid={!!errors.sheet_name}
                                />
                                {errors.sheet_name ? (
                                    <FieldError>{errors.sheet_name}</FieldError>
                                ) : (
                                    <p className="text-xs font-normal text-slate-500">
                                        Opsional, default: sheet aktif
                                    </p>
                                )}
                            </label>
                            <label className="block space-y-2 text-sm font-medium text-slate-700">
                                File Excel {title}
                                <div className="rounded-2xl border-2 border-dashed border-emerald-200 bg-emerald-50/40 p-5 transition hover:bg-emerald-50/70">
                                    <Input
                                        type="file"
                                        accept=".xlsx,.xlsm,.xls"
                                        className="cursor-pointer"
                                        onChange={(event) =>
                                            setData(
                                                'file',
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        aria-invalid={!!errors.file}
                                    />
                                    <p className="mt-2 text-xs font-normal text-slate-500">
                                        Format .xlsx, .xls, atau .xlsm. Maksimal
                                        50MB.
                                    </p>
                                </div>
                                {errors.file && (
                                    <FieldError>{errors.file}</FieldError>
                                )}
                            </label>
                            <button
                                type="submit"
                                disabled={processing}
                                className="inline-flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 text-sm font-semibold text-white shadow-lg shadow-emerald-600/20 transition hover:bg-emerald-700 disabled:opacity-50"
                            >
                                <UploadCloud className="size-4" />
                                {processing
                                    ? 'Memproses Excel...'
                                    : `Upload & proses batch ${title.toLowerCase()}`}
                            </button>
                        </form>
                    </section>
                    <div className="space-y-6">
                        <section className="rounded-3xl border border-emerald-100 bg-white p-6 shadow-sm">
                            <div className="flex items-center gap-3 text-emerald-700">
                                <Sparkles className="size-5" />
                                <h3 className="text-base font-semibold text-slate-900">
                                    Panduan Format File {title}
                                </h3>
                            </div>
                            <p className="mt-1 text-xs text-slate-500">
                                Pastikan header kolom sesuai agar data mudah
                                dicocokkan.
                            </p>
                            <ul className="mt-4 space-y-2.5 text-xs text-slate-600">
                                {(isJasa
                                    ? [
                                          [
                                              'NIP, Nama, Departemen:',
                                              'Dipakai sebagai identitas karyawan pada slip.',
                                          ],
                                          [
                                              'Masa Kerja dan Jasa:',
                                              'Nilai jasa ditampilkan sebagai satu-satunya rincian nominal.',
                                          ],
                                          [
                                              'Email (opsional):',
                                              'Cantumkan untuk mengirim slip jasa secara massal.',
                                          ],
                                      ]
                                    : [
                                          [
                                              'NIP, Nama, Email:',
                                              'Wajib untuk mengidentifikasi karyawan dan mengirim slip.',
                                          ],
                                          [
                                              'Data kehadiran:',
                                              'Sertakan Hadir, Cuti, Sakit, Izin, Alfa, dan Terlambat.',
                                          ],
                                          [
                                              'Rincian payroll:',
                                              'Header Excel harus sesuai dengan nama kolom payroll.',
                                          ],
                                      ]
                                ).map(([title, description]) => (
                                    <li
                                        key={title}
                                        className="flex items-start gap-2 rounded-xl bg-slate-50 p-2.5"
                                    >
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        <span>
                                            <strong className="font-semibold text-slate-800">
                                                {title}
                                            </strong>{' '}
                                            {description}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="rounded-3xl border border-emerald-100 bg-white p-6 shadow-sm">
                            <div className="flex items-center justify-between border-b border-slate-100 pb-4">
                                <h3 className="text-base font-semibold text-slate-900">
                                    Import Terbaru
                                </h3>
                                <FileText className="size-4 text-slate-400" />
                            </div>
                            <div className="mt-4 space-y-3">
                                {recentImports.length === 0 ? (
                                    <p className="text-xs text-slate-400">
                                        Belum ada batch {title.toLowerCase()}.
                                    </p>
                                ) : (
                                    recentImports.map((item) => (
                                        <div
                                            key={item.id}
                                            className="rounded-2xl border border-slate-100 bg-slate-50/60 p-3 text-xs"
                                        >
                                            <div className="flex items-center justify-between gap-3">
                                                <div>
                                                    <span className="font-semibold text-slate-800">
                                                        {item.period}
                                                    </span>
                                                    <p className="mt-1 text-slate-500">
                                                        {item.file_name} ·{' '}
                                                        {item.employees_count ??
                                                            0}{' '}
                                                        karyawan
                                                    </p>
                                                </div>
                                                <span className="rounded-md bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800">
                                                    {title}
                                                </span>
                                            </div>
                                            <Link
                                                href={
                                                    isJasa
                                                        ? jasaDetail.url(
                                                              item.id,
                                                          )
                                                        : payrollDetail.url(
                                                              item.id,
                                                          )
                                                }
                                                className="mt-3 inline-flex items-center gap-1 font-medium text-emerald-700 transition hover:text-emerald-800 hover:underline"
                                            >
                                                Buka detail
                                                <ArrowRight className="size-3.5" />
                                            </Link>
                                        </div>
                                    ))
                                )}
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
