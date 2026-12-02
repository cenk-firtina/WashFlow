import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, ChevronDown, Clock, Loader2, Search, Star, UserPlus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, apiError } from '../lib/api';
import { formatTRY } from '../lib/format';
import type { Service, Ticket, VehicleBrand, VehicleSegment, VehicleSegmentOption } from '../types';

// Aranabilir marka dropdown: yazarak filtreler, listeden secer; listede yoksa
// yazilan metin serbest marka olarak kalir (bilinmeyen markalar icin).
function BrandCombobox({ brands, value, onChange }: { brands: VehicleBrand[]; value: string; onChange: (v: string) => void }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const blurTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Acikken yazilani, kapaliyken secili degeri goster.
  const inputValue = open ? query : value;
  const q = query.trim().toLowerCase();
  const matches = (open && q ? brands.filter((b) => b.name.toLowerCase().includes(q)) : brands)
    .slice()
    .sort((a, b) => Number(b.isPopular) - Number(a.isPopular) || a.name.localeCompare(b.name, 'tr'));

  function pick(name: string) {
    onChange(name);
    setQuery('');
    setOpen(false);
  }

  return (
    <div className="relative">
      <div className="relative">
        <input
          value={inputValue}
          onFocus={() => {
            setQuery('');
            setOpen(true);
          }}
          onChange={(e) => {
            setQuery(e.target.value);
            onChange(e.target.value); // serbest metin de deger olur
            setOpen(true);
          }}
          onBlur={() => {
            blurTimer.current = setTimeout(() => setOpen(false), 120);
          }}
          placeholder="Marka ara veya seç..."
          className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 pr-16 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
        />
        {value && (
          <button
            type="button"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => pick('')}
            className="absolute right-8 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
            title="Temizle"
          >
            <X className="h-4 w-4" />
          </button>
        )}
        <ChevronDown className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
      </div>

      {open && (
        <ul className="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
          {matches.length === 0 && (
            <li className="px-3 py-2 text-sm text-slate-400">Eşleşme yok — yazdığınız marka kullanılacak.</li>
          )}
          {matches.map((b) => (
            <li key={b.id}>
              <button
                type="button"
                onMouseDown={(e) => {
                  e.preventDefault();
                  if (blurTimer.current) clearTimeout(blurTimer.current);
                }}
                onClick={() => pick(b.name)}
                className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-brand-50 ${
                  b.name === value ? 'bg-brand-50 font-medium text-brand-700' : 'text-slate-700'
                }`}
              >
                {b.isPopular && <Star className="h-3.5 w-3.5 fill-amber-400 text-amber-400" />}
                {b.name}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export default function IntakePage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [plate, setPlate] = useState('');
  const [customerId, setCustomerId] = useState<number | null>(null);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [brand, setBrand] = useState('');
  const [model, setModel] = useState('');
  const [segment, setSegment] = useState<VehicleSegment>('SEDAN');
  const [allowMarketingSms, setAllowMarketingSms] = useState(true);
  const [notes, setNotes] = useState('');
  const [selected, setSelected] = useState<number[]>([]);
  const [lookupState, setLookupState] = useState<'idle' | 'found' | 'new'>('idle');
  const [error, setError] = useState('');
  const [createdTicket, setCreatedTicket] = useState<Ticket | null>(null);

  const { data: services = [] } = useQuery({
    queryKey: ['services'],
    queryFn: async () => (await api.get<Service[]>('/services')).data,
  });

  const { data: brands = [] } = useQuery({
    queryKey: ['brands'],
    queryFn: async () => (await api.get<VehicleBrand[]>('/brands')).data,
  });

  const { data: segments = [] } = useQuery({
    queryKey: ['segments'],
    queryFn: async () => (await api.get<VehicleSegmentOption[]>('/segments')).data,
  });
  // Secili segment listede yoksa ilk aktif segmente don.
  useEffect(() => {
    if (segments.length && !segments.some((s) => s.code === segment)) {
      setSegment(segments[0].code);
    }
  }, [segments]); // eslint-disable-line react-hooks/exhaustive-deps

  const lookup = useMutation({
    mutationFn: async (p: string) => (await api.get('/vehicles/lookup', { params: { plate: p } })).data,
    onSuccess: (data) => {
      if (data.found && data.vehicle) {
        const v = data.vehicle;
        setCustomerId(v.customer.id);
        setName(v.customer.name);
        setPhone(v.customer.phone);
        // brandModel ("Volkswagen Passat") -> marka + model olarak ayir.
        const bm = (v.brandModel ?? '').trim();
        const list = queryClient.getQueryData<VehicleBrand[]>(['brands']) ?? [];
        const matched = list.find((b) => bm.toLowerCase().startsWith(b.name.toLowerCase()));
        if (matched) {
          setBrand(matched.name);
          setModel(bm.slice(matched.name.length).trim());
        } else {
          setBrand('');
          setModel(bm);
        }
        setSegment(v.segment);
        setAllowMarketingSms(v.customer.allowMarketingSms);
        setLookupState('found');
      } else {
        // Yeni plaka: onceki kayitli plakadan dolan bilgileri temizle.
        setCustomerId(null);
        setName('');
        setPhone('');
        setBrand('');
        setModel('');
        setSegment(segments[0]?.code ?? 'SEDAN');
        setAllowMarketingSms(true);
        setLookupState('new');
      }
    },
  });

  const create = useMutation({
    mutationFn: async () => {
      const payload = {
        plate,
        brandModel: [brand, model].map((s) => s.trim()).filter(Boolean).join(' ') || undefined,
        segment,
        notes: notes || undefined,
        serviceIds: selected,
        customer: customerId
          ? { id: customerId }
          : { name, phone, allowMarketingSms },
      };
      return (await api.post<Ticket>('/tickets', payload)).data;
    },
    onSuccess: (ticket) => {
      queryClient.invalidateQueries({ queryKey: ['board'] });
      setCreatedTicket(ticket);
    },
    onError: (err) => setError(apiError(err)),
  });

  const total = services.filter((s) => selected.includes(s.id)).reduce((sum, s) => sum + Number(s.price), 0);
  const totalMinutes = services
    .filter((s) => selected.includes(s.id))
    .reduce((sum, s) => sum + s.durationMinutes, 0);

  function toggleService(id: number) {
    setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  }

  function resetForm() {
    setPlate('');
    setCustomerId(null);
    setName('');
    setPhone('');
    setBrand('');
    setModel('');
    setSegment('SEDAN');
    setNotes('');
    setSelected([]);
    setLookupState('idle');
    setError('');
    setCreatedTicket(null);
  }

  function onPlateBlur() {
    const trimmed = plate.trim();
    if (trimmed.length >= 4) lookup.mutate(trimmed);
  }

  // ---- Basari ekrani ----
  if (createdTicket) {
    return (
      <div className="mx-auto max-w-lg rounded-2xl bg-white p-8 text-center shadow-card">
        <CheckCircle2 className="mx-auto mb-3 h-16 w-16 text-green-500" />
        <h2 className="text-2xl font-bold">Araç Kabul Edildi</h2>
        <p className="mt-1 text-slate-500">
          Bilet <span className="font-mono font-semibold">{createdTicket.ticketCode}</span> oluşturuldu, müşteriye
          kabul WhatsApp mesajı kuyruğa alındı.
        </p>
        <div className="mt-4 rounded-xl bg-slate-50 p-4 text-left text-sm">
          <p><b>Plaka:</b> {createdTicket.vehicle.plate}</p>
          <p><b>Müşteri:</b> {createdTicket.vehicle.customer.name}</p>
          <p><b>Tahmini teslim:</b> {createdTicket.estimatedReadyAt ? new Date(createdTicket.estimatedReadyAt).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' }) : '-'}</p>
          <p><b>Takip linki:</b> <span className="font-mono">/t/{createdTicket.trackingToken}</span></p>
        </div>
        <div className="mt-6 flex gap-3">
          <button onClick={resetForm} className="flex-1 rounded-lg bg-brand-600 py-3 font-semibold text-white hover:bg-brand-700">
            Yeni Kabul
          </button>
          <button onClick={() => navigate('/')} className="flex-1 rounded-lg border border-slate-300 py-3 font-semibold text-slate-700 hover:bg-slate-50">
            Panoya Git
          </button>
        </div>
      </div>
    );
  }

  const canSubmit = plate.trim().length >= 4 && selected.length > 0 && (customerId || (name && phone));

  return (
    <div className="grid gap-6 lg:grid-cols-3">
      {/* SOL: Arac & Musteri */}
      <div className="space-y-6 lg:col-span-2">
        <section className="rounded-2xl bg-white p-6 shadow-card">
          <h2 className="mb-4 text-lg font-semibold">1. Araç Bilgisi</h2>
          <label className="mb-1 block text-sm font-medium text-slate-700">Plaka</label>
          <div className="flex gap-2">
            <input
              value={plate}
              onChange={(e) => setPlate(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))}
              onBlur={onPlateBlur}
              placeholder="34ABC123"
              className="w-full rounded-lg border border-slate-300 px-4 py-3 text-lg font-mono uppercase tracking-wider outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
            />
            <button
              onClick={onPlateBlur}
              disabled={lookup.isPending}
              className="flex items-center gap-2 rounded-lg bg-slate-800 px-4 text-white hover:bg-slate-900 disabled:opacity-60"
            >
              {lookup.isPending ? <Loader2 className="h-5 w-5 animate-spin" /> : <Search className="h-5 w-5" />}
              Sorgula
            </button>
          </div>

          {lookupState === 'found' && (
            <p className="mt-2 flex items-center gap-1 text-sm text-green-600">
              <CheckCircle2 className="h-4 w-4" /> Kayıtlı müşteri bulundu, bilgiler dolduruldu.
            </p>
          )}
          {lookupState === 'new' && (
            <p className="mt-2 flex items-center gap-1 text-sm text-amber-600">
              <UserPlus className="h-4 w-4" /> Yeni plaka. Lütfen müşteri bilgilerini girin.
            </p>
          )}

          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-sm font-medium text-slate-700">Marka</label>
              <BrandCombobox brands={brands} value={brand} onChange={setBrand} />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium text-slate-700">Model</label>
              <input
                value={model}
                onChange={(e) => setModel(e.target.value)}
                placeholder="Passat 1.6 TDI"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="mb-1 block text-sm font-medium text-slate-700">Segment</label>
              <div className="flex flex-wrap gap-2">
                {segments.length === 0 && (
                  <p className="text-sm text-slate-400">Segment tanımlı değil. Ayarlar &gt; Segmentler'den ekleyin.</p>
                )}
                {segments.map((s) => (
                  <button
                    key={s.id}
                    onClick={() => setSegment(s.code)}
                    className={`min-w-[88px] flex-1 rounded-lg border py-2 text-sm font-medium ${
                      segment === s.code ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-slate-300 text-slate-600'
                    }`}
                  >
                    {s.label}
                  </button>
                ))}
              </div>
            </div>
          </div>
        </section>

        <section className="rounded-2xl bg-white p-6 shadow-card">
          <h2 className="mb-4 text-lg font-semibold">2. Müşteri</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-sm font-medium text-slate-700">Ad Soyad</label>
              <input
                value={name}
                onChange={(e) => setName(e.target.value)}
                disabled={!!customerId}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100 disabled:bg-slate-100"
              />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium text-slate-700">Telefon</label>
              <input
                value={phone}
                onChange={(e) => setPhone(e.target.value)}
                disabled={!!customerId}
                placeholder="05xxxxxxxxx"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100 disabled:bg-slate-100"
              />
            </div>
          </div>
          {!customerId && (
            <label className="mt-3 flex items-center gap-2 text-sm text-slate-600">
              <input type="checkbox" checked={allowMarketingSms} onChange={(e) => setAllowMarketingSms(e.target.checked)} />
              Kampanya / hatırlatma mesajlarına izin veriyor
            </label>
          )}
        </section>

        <section className="rounded-2xl bg-white p-6 shadow-card">
          <h2 className="mb-4 text-lg font-semibold">3. Hizmetler</h2>
          <div className="grid gap-3 sm:grid-cols-2">
            {services.map((s) => {
              const active = selected.includes(s.id);
              return (
                <button
                  key={s.id}
                  onClick={() => toggleService(s.id)}
                  className={`flex items-center justify-between rounded-xl border p-4 text-left transition ${
                    active ? 'border-brand-600 bg-brand-50' : 'border-slate-200 hover:border-slate-300'
                  }`}
                >
                  <div>
                    <p className="font-medium">{s.name}</p>
                    <div className="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                      <span className="rounded bg-slate-100 px-1.5 py-0.5">{s.category}</span>
                      <span>{s.durationMinutes} dk</span>
                    </div>
                  </div>
                  <span className="font-semibold text-slate-700">{formatTRY(s.price)}</span>
                </button>
              );
            })}
          </div>
          <div className="mt-4">
            <label className="mb-1 block text-sm font-medium text-slate-700">Not (opsiyonel)</label>
            <textarea
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              rows={2}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
            />
          </div>
        </section>
      </div>

      {/* SAG: Ozet */}
      <aside className="lg:col-span-1">
        <div className="sticky top-20 rounded-2xl bg-white p-6 shadow-card">
          <h2 className="mb-4 text-lg font-semibold">Özet</h2>
          <div className="space-y-2 text-sm">
            <div className="flex justify-between"><span className="text-slate-500">Seçili hizmet</span><span>{selected.length}</span></div>
            <div className="flex items-center justify-between">
              <span className="text-slate-500">Tahmini süre</span>
              <span className="flex items-center gap-1"><Clock className="h-4 w-4" /> {totalMinutes} dk</span>
            </div>
            <div className="flex justify-between border-t border-slate-100 pt-2 text-base font-bold">
              <span>Toplam</span><span>{formatTRY(total)}</span>
            </div>
          </div>

          {error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{error}</p>}

          <button
            onClick={() => create.mutate()}
            disabled={!canSubmit || create.isPending}
            className="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-green-600 py-4 text-lg font-bold text-white transition hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            {create.isPending && <Loader2 className="h-5 w-5 animate-spin" />}
            Kabul Et
          </button>
          <p className="mt-2 text-center text-xs text-slate-400">
            Kabul edildiğinde müşteriye otomatik kabul WhatsApp mesajı gönderilir.
          </p>
        </div>
      </aside>
    </div>
  );
}
