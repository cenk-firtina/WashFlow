import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Car, Loader2, Pencil, Plus, Power, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { api, apiError } from '../lib/api';
import { useAuth } from '../store/auth';
import type { VehicleSegmentOption } from '../types';

interface FormState {
  id: number | null;
  code: string;
  label: string;
  sortOrder: string;
}
const EMPTY: FormState = { id: null, code: '', label: '', sortOrder: '' };

export function SegmentsManager() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const isAdmin = user?.role === 'ADMIN';

  const [form, setForm] = useState<FormState>(EMPTY);
  const [error, setError] = useState('');
  const [confirmSeg, setConfirmSeg] = useState<VehicleSegmentOption | null>(null);

  const { data: segments = [] } = useQuery({
    queryKey: ['segmentsAll'],
    queryFn: async () => (await api.get<VehicleSegmentOption[]>('/segments', { params: { all: true } })).data,
  });

  function invalidate() {
    queryClient.invalidateQueries({ queryKey: ['segmentsAll'] });
    queryClient.invalidateQueries({ queryKey: ['segments'] }); // kabul ekranindaki segment secimi
  }

  const save = useMutation({
    mutationFn: async () => {
      const body = {
        code: form.code.trim().toUpperCase(),
        label: form.label.trim(),
        ...(form.sortOrder.trim() ? { sortOrder: Number(form.sortOrder) } : {}),
      };
      if (form.id) return (await api.patch(`/segments/${form.id}`, body)).data;
      return (await api.post('/segments', body)).data;
    },
    onSuccess: () => { invalidate(); setForm(EMPTY); setError(''); },
    onError: (err) => setError(apiError(err)),
  });

  const patchSeg = useMutation({
    mutationFn: async ({ id, data }: { id: number; data: Partial<VehicleSegmentOption> }) =>
      (await api.patch(`/segments/${id}`, data)).data,
    onSuccess: invalidate,
    onError: (err) => setError(apiError(err)),
  });

  const removeSeg = useMutation({
    mutationFn: async (id: number) => (await api.delete(`/segments/${id}`)).data,
    onSuccess: () => { invalidate(); setError(''); setConfirmSeg(null); },
    onError: (err) => { setError(apiError(err)); setConfirmSeg(null); }, // 409: araçta kullanılıyor
  });

  const canSubmit = form.code.trim().length >= 1 && form.label.trim().length >= 1;

  return (
    <section className="rounded-2xl bg-white p-6 shadow-card">
      <div className="mb-4 flex items-center justify-between">
        <h2 className="flex items-center gap-2 text-lg font-semibold">
          <Car className="h-5 w-5 text-brand-600" /> Araç Segmentleri
        </h2>
        <span className="text-sm text-slate-400">{segments.filter((s) => s.active).length} aktif segment</span>
      </div>

      {isAdmin && (
        <div className="mb-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
          <p className="mb-3 text-sm font-medium text-slate-600">
            {form.id ? `Segment düzenleniyor (#${form.id})` : 'Yeni segment ekle'}
          </p>
          <div className="flex flex-wrap items-center gap-3">
            <input
              value={form.label}
              onChange={(e) => setForm((f) => ({ ...f, label: e.target.value }))}
              placeholder="Etiket (ör. Pickup)"
              className="min-w-[160px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
            <input
              value={form.code}
              onChange={(e) => setForm((f) => ({ ...f, code: e.target.value.toUpperCase() }))}
              placeholder="Kod (ör. PICKUP)"
              disabled={!!form.id}
              className="w-36 rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase disabled:bg-slate-100"
            />
            <input
              value={form.sortOrder}
              onChange={(e) => setForm((f) => ({ ...f, sortOrder: e.target.value.replace(/[^0-9]/g, '') }))}
              placeholder="Sıra"
              className="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
            <button
              onClick={() => save.mutate()}
              disabled={!canSubmit || save.isPending}
              className="flex items-center gap-1 rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-50"
            >
              {save.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : form.id ? <Check className="h-4 w-4" /> : <Plus className="h-4 w-4" />}
              {form.id ? 'Güncelle' : 'Ekle'}
            </button>
            {form.id && (
              <button onClick={() => { setForm(EMPTY); setError(''); }} className="rounded-lg border border-slate-300 px-2 py-2 text-slate-500 hover:bg-white">
                <X className="h-4 w-4" />
              </button>
            )}
          </div>
          <p className="mt-2 text-xs text-slate-400">Kod araçlarda saklanır, sonradan değiştirilemez. Etiket ekranda görünür.</p>
          {error && <p className="mt-2 text-sm text-red-600">{error}</p>}
        </div>
      )}

      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-slate-100 text-slate-400">
              <th className="py-2 pr-4 font-medium">Sıra</th>
              <th className="py-2 pr-4 font-medium">Etiket</th>
              <th className="py-2 pr-4 font-medium">Kod</th>
              <th className="py-2 pr-4 font-medium">Durum</th>
              {isAdmin && <th className="py-2 pr-4 text-right font-medium">İşlem</th>}
            </tr>
          </thead>
          <tbody>
            {segments.length === 0 && (
              <tr><td colSpan={isAdmin ? 5 : 4} className="py-8 text-center text-slate-400">Segment yok.</td></tr>
            )}
            {segments.map((s) => (
              <tr key={s.id} className={`border-b border-slate-50 ${!s.active ? 'opacity-50' : ''}`}>
                <td className="py-2 pr-4 text-slate-400">{s.sortOrder}</td>
                <td className="py-2 pr-4 font-medium">{s.label}</td>
                <td className="py-2 pr-4 font-mono text-slate-500">{s.code}</td>
                <td className="py-2 pr-4">
                  <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${s.active ? 'bg-green-100 text-green-700' : 'bg-slate-200 text-slate-500'}`}>
                    {s.active ? 'Aktif' : 'Pasif'}
                  </span>
                </td>
                {isAdmin && (
                  <td className="py-2 pr-4">
                    <div className="flex justify-end gap-1">
                      <button onClick={() => setForm({ id: s.id, code: s.code, label: s.label, sortOrder: String(s.sortOrder) })} title="Düzenle" className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100">
                        <Pencil className="h-4 w-4" />
                      </button>
                      <button
                        onClick={() => patchSeg.mutate({ id: s.id, data: { active: !s.active } })}
                        title={s.active ? 'Pasifleştir' : 'Aktifleştir'}
                        className={`rounded-lg p-1.5 ${s.active ? 'text-amber-500 hover:bg-amber-50' : 'text-green-500 hover:bg-green-50'}`}
                      >
                        <Power className="h-4 w-4" />
                      </button>
                      <button
                        onClick={() => { setError(''); setConfirmSeg(s); }}
                        title="Kalıcı sil"
                        className="rounded-lg p-1.5 text-red-400 hover:bg-red-50"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {!isAdmin && (
        <p className="mt-3 text-xs text-slate-400">Segment ekleme/düzenleme yetkisi yalnızca yöneticidedir.</p>
      )}

      {confirmSeg && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
          onClick={() => !removeSeg.isPending && setConfirmSeg(null)}
        >
          <div className="w-full max-w-sm rounded-2xl bg-white p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
            <div className="mb-3 flex items-center gap-3">
              <span className="rounded-full bg-red-50 p-2 text-red-500"><Trash2 className="h-5 w-5" /></span>
              <h3 className="text-lg font-semibold">Segmenti sil</h3>
            </div>
            <p className="text-sm text-slate-600">
              <b>{confirmSeg.label}</b> ({confirmSeg.code}) segmenti kalıcı olarak silinecek. Bu işlem geri alınamaz.
            </p>
            <p className="mt-1 text-xs text-slate-400">Araçta kullanılan segment silinemez; onun yerine pasifleştirin.</p>
            <div className="mt-5 flex justify-end gap-3">
              <button
                onClick={() => setConfirmSeg(null)}
                disabled={removeSeg.isPending}
                className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:opacity-60"
              >
                Vazgeç
              </button>
              <button
                onClick={() => removeSeg.mutate(confirmSeg.id)}
                disabled={removeSeg.isPending}
                className="flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-60"
              >
                {removeSeg.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : <Trash2 className="h-4 w-4" />}
                Sil
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}
