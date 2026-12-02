import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ImageIcon, Loader2, MessageCircle, Save, Trash2, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { api, apiError } from '../../lib/api';
import type { SystemSettings } from '../../types';

const KEYS = {
  intake: 'intake_wa_enabled',
  ready: 'ready_wa_enabled',
  retention: 'retention_wa_enabled',
  threshold: 'retention_days_threshold',
  cooldown: 'retention_cooldown_days',
  lang: 'wa_lang',
  waTplIntake: 'wa_tpl_intake',
  waTplReady: 'wa_tpl_ready',
  waTplRetention: 'wa_tpl_retention',
  tplIntake: 'tpl_intake',
  tplReady: 'tpl_ready',
  tplRetention: 'tpl_retention',
  headerImage: 'wa_header_image_url',
};

const fileToDataUrl = (file: File) =>
  new Promise<string>((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result as string);
    reader.onerror = () => reject(new Error('Dosya okunamadi.'));
    reader.readAsDataURL(file);
  });

// Template header gorseli: yukle / onizle / varsayilana dondur.
function HeaderImageCard({ currentUrl }: { currentUrl: string }) {
  const queryClient = useQueryClient();
  const inputRef = useRef<HTMLInputElement>(null);
  const [error, setError] = useState('');
  // currentUrl bos ise paket varsayilani (/wp-image.jpeg) gosterilir.
  const previewSrc = currentUrl || '/wp-image.jpeg';

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['settings'] });

  const upload = useMutation({
    mutationFn: async (file: File) => {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type))
        throw new Error('Sadece JPEG, PNG veya WEBP.');
      if (file.size > 5 * 1024 * 1024) throw new Error('Gorsel 5MB sinirini asiyor.');
      const dataUrl = await fileToDataUrl(file);
      return (await api.post<{ url: string }>('/settings/header-image', { dataUrl })).data;
    },
    onSuccess: () => {
      setError('');
      refresh();
    },
    onError: (err) => setError(apiError(err)),
  });

  const reset = useMutation({
    mutationFn: async () => (await api.delete('/settings/header-image')).data,
    onSuccess: () => {
      setError('');
      refresh();
    },
    onError: (err) => setError(apiError(err)),
  });

  const busy = upload.isPending || reset.isPending;

  return (
    <section className="space-y-4 rounded-2xl bg-white p-6 shadow-card">
      <div>
        <h3 className="flex items-center gap-2 text-base font-semibold">
          <ImageIcon className="h-4 w-4 text-brand-600" /> Mesaj Başlık Görseli (banner)
        </h3>
        <p className="mt-1 text-xs text-slate-500">
          WhatsApp mesajının üstünde çıkan görsel. Meta template'i <b>IMAGE header</b> ile onaylı olmalı.
          Değiştirmek yeni gönderilen mesajları etkiler.
        </p>
      </div>

      <div className="flex flex-wrap items-center gap-4">
        <img
          src={previewSrc}
          alt="Başlık görseli önizleme"
          className="h-24 w-44 rounded-lg border border-slate-200 object-cover"
        />
        <div className="flex flex-col gap-2">
          <input
            ref={inputRef}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            className="hidden"
            onChange={(e) => {
              const f = e.target.files?.[0];
              if (f) upload.mutate(f);
              e.target.value = '';
            }}
          />
          <button
            type="button"
            onClick={() => inputRef.current?.click()}
            disabled={busy}
            className="flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60"
          >
            {upload.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : <Upload className="h-4 w-4" />}
            Görsel Yükle
          </button>
          {currentUrl && (
            <button
              type="button"
              onClick={() => reset.mutate()}
              disabled={busy}
              className="flex items-center gap-2 rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-500 hover:border-red-200 hover:text-red-500 disabled:opacity-60"
            >
              <Trash2 className="h-4 w-4" /> Varsayılana Dön
            </button>
          )}
        </div>
      </div>
      {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{error}</p>}
    </section>
  );
}

function Toggle({ checked, onChange, label, desc }: { checked: boolean; onChange: (v: boolean) => void; label: string; desc: string }) {
  return (
    <label className="flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-4">
      <div>
        <p className="font-medium">{label}</p>
        <p className="text-sm text-slate-500">{desc}</p>
      </div>
      <button
        type="button"
        onClick={() => onChange(!checked)}
        className={`relative h-6 w-11 shrink-0 rounded-full transition ${checked ? 'bg-green-500' : 'bg-slate-300'}`}
      >
        <span className={`absolute top-0.5 h-5 w-5 rounded-full bg-white transition ${checked ? 'left-5' : 'left-0.5'}`} />
      </button>
    </label>
  );
}

export default function NotificationSettings() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState<SystemSettings>({});
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['settings'],
    queryFn: async () => (await api.get<SystemSettings>('/settings')).data,
  });

  useEffect(() => {
    if (data) setForm(data);
  }, [data]);

  const save = useMutation({
    mutationFn: async () => (await api.patch<SystemSettings>('/settings', form)).data,
    onSuccess: (updated) => {
      setForm(updated);
      queryClient.invalidateQueries({ queryKey: ['settings'] });
      setSaved(true);
      setError('');
      setTimeout(() => setSaved(false), 2500);
    },
    onError: (err) => setError(apiError(err)),
  });

  const set = (key: string, value: string) => setForm((f) => ({ ...f, [key]: value }));
  const bool = (key: string) => form[key] === 'true';

  return (
    <div className="space-y-6">
      <h2 className="flex items-center gap-2 text-xl font-bold">
        <MessageCircle className="h-5 w-5 text-green-600" /> WhatsApp Bildirimleri
      </h2>

      <section className="space-y-3 rounded-2xl bg-white p-6 shadow-card">
        <h3 className="text-base font-semibold">Otomatik Bildirim Anahtarları</h3>
        <Toggle checked={bool(KEYS.intake)} onChange={(v) => set(KEYS.intake, String(v))} label="Araç Kabul (INTAKE)" desc="Bilet açıldığında müşteriye WhatsApp." />
        <Toggle checked={bool(KEYS.ready)} onChange={(v) => set(KEYS.ready, String(v))} label="Teslime Hazır (READY)" desc="Durum 'Hazır' olunca WhatsApp." />
      </section>

      <HeaderImageCard currentUrl={form[KEYS.headerImage] ?? ''} />

      <section className="space-y-4 rounded-2xl bg-white p-6 shadow-card">
        <div>
          <h3 className="text-base font-semibold">Meta Template Eşlemesi</h3>
          <p className="mt-1 text-xs text-slate-500">
            Mesaj metinleri Meta Business'ta onaylanan template'lerde tanımlıdır. Buraya her mesaj tipi için
            <b> onaylı template adını</b> ve <b>dil kodunu</b> girin. Parametre sırası:
            INTAKE → ad, plaka, hizmetler+toplam · READY → ad, plaka.
          </p>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="mb-1 block text-sm font-medium text-slate-700">Dil kodu</label>
            <input value={form[KEYS.lang] ?? ''} onChange={(e) => set(KEYS.lang, e.target.value)} placeholder="tr" className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono" />
          </div>
          <div />
          {[
            { key: KEYS.waTplIntake, label: 'INTAKE template adı' },
            { key: KEYS.waTplReady, label: 'READY template adı' },
          ].map((t) => (
            <div key={t.key}>
              <label className="mb-1 block text-sm font-medium text-slate-700">{t.label}</label>
              <input value={form[t.key] ?? ''} onChange={(e) => set(t.key, e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
            </div>
          ))}
        </div>
      </section>

      <section className="space-y-4 rounded-2xl bg-white p-6 shadow-card">
        <div>
          <h3 className="text-base font-semibold">Önizleme Metinleri (log için)</h3>
          <p className="mt-1 text-xs text-slate-500">
            Panelde/loglarda görünecek okunur metin. Gerçek gönderim Meta template'i ile yapılır; bu metni
            template ile aynı tutmanız önerilir. Yer tutucular:{' '}
            <code className="rounded bg-slate-100 px-1">{'{ad}'}</code>{' '}
            <code className="rounded bg-slate-100 px-1">{'{plaka}'}</code>{' '}
            <code className="rounded bg-slate-100 px-1">{'{hizmetler}'}</code>{' '}
            <span className="text-slate-400">(sadece INTAKE)</span>
          </p>
        </div>
        {[
          { key: KEYS.tplIntake, label: 'Kabul (INTAKE)' },
          { key: KEYS.tplReady, label: 'Teslime Hazır (READY)' },
        ].map((t) => (
          <div key={t.key}>
            <label className="mb-1 block text-sm font-medium text-slate-700">{t.label}</label>
            <textarea
              rows={2}
              value={form[t.key] ?? ''}
              onChange={(e) => set(t.key, e.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
        ))}
      </section>

      {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{error}</p>}

      <div className="flex items-center gap-3">
        <button
          onClick={() => save.mutate()}
          disabled={save.isPending}
          className="flex items-center gap-2 rounded-xl bg-brand-600 px-6 py-3 font-semibold text-white hover:bg-brand-700 disabled:opacity-60"
        >
          {save.isPending ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
          Kaydet
        </button>
        {saved && <span className="text-sm font-medium text-green-600">Ayarlar kaydedildi ✓</span>}
      </div>
    </div>
  );
}
