import fs from 'fs';
import path from 'path';
import { Request, Response } from 'express';
import { z } from 'zod';
import { ApiError } from '../../lib/http';
import { env } from '../../config/env';
import { SETTING_KEYS, getAllSettings, updateSettings } from '../../services/settings.service';

// Yuklenen header gorseli server/uploads altinda tutulur (redeploy'a kadar kalici).
const UPLOADS_DIR = path.resolve(__dirname, '../../../uploads');
const EXT_BY_MIME: Record<string, string> = {
  'image/jpeg': '.jpg',
  'image/png': '.png',
  'image/webp': '.webp',
};

// Tum ayarlari dondur (frontend ayar ekrani icin).
export async function getAll(_req: Request, res: Response) {
  res.json(await getAllSettings());
}

const boolStr = z.enum(['true', 'false']);
const patchSchema = z
  .object({
    [SETTING_KEYS.intakeEnabled]: boolStr,
    [SETTING_KEYS.readyEnabled]: boolStr,
    [SETTING_KEYS.retentionEnabled]: boolStr,
    [SETTING_KEYS.retentionDaysThreshold]: z.string().regex(/^\d+$/),
    [SETTING_KEYS.retentionCooldownDays]: z.string().regex(/^\d+$/),
    [SETTING_KEYS.waLang]: z.string().min(2).max(10),
    [SETTING_KEYS.waTplIntake]: z.string().min(1),
    [SETTING_KEYS.waTplReady]: z.string().min(1),
    [SETTING_KEYS.waTplRetention]: z.string().min(1),
    [SETTING_KEYS.tplIntake]: z.string().min(5),
    [SETTING_KEYS.tplReady]: z.string().min(5),
    [SETTING_KEYS.tplRetention]: z.string().min(5),
  })
  .partial();

export async function update(req: Request, res: Response) {
  const patch = patchSchema.parse(req.body);
  await updateSettings(patch);
  res.json(await getAllSettings());
}

// --- Template header gorseli: yukleme (ADMIN) + public servis ---

const uploadSchema = z.object({
  // data:image/jpeg;base64,.... bicimi
  dataUrl: z.string().regex(/^data:image\/(jpeg|png|webp);base64,/, 'Gecersiz gorsel (jpeg/png/webp olmali).'),
});

export async function uploadHeaderImage(req: Request, res: Response) {
  const { dataUrl } = uploadSchema.parse(req.body);
  const mime = dataUrl.slice(5, dataUrl.indexOf(';'));
  const ext = EXT_BY_MIME[mime];
  if (!ext) throw new ApiError(400, 'Desteklenmeyen gorsel turu.');

  const buf = Buffer.from(dataUrl.slice(dataUrl.indexOf(',') + 1), 'base64');
  if (buf.length === 0) throw new ApiError(400, 'Bos gorsel.');
  if (buf.length > 5 * 1024 * 1024) throw new ApiError(400, 'Gorsel 5MB sinirini asiyor.');

  fs.mkdirSync(UPLOADS_DIR, { recursive: true });
  // Eski header.* dosyalarini temizle (tek gorsel tutariz).
  for (const f of fs.readdirSync(UPLOADS_DIR)) {
    if (f.startsWith('header.')) fs.rmSync(path.join(UPLOADS_DIR, f), { force: true });
  }
  fs.writeFileSync(path.join(UPLOADS_DIR, `header${ext}`), buf);

  // Meta'nin erisebilmesi icin mutlak URL; ?v ile cache kirilir.
  const url = `${env.publicBaseUrl}/api/settings/header-image?v=${Date.now()}`;
  await updateSettings({ [SETTING_KEYS.waHeaderImageUrl]: url });
  res.json({ url });
}

// Public: Meta ve panel bu adresten gorseli ceker (auth yok).
export async function serveHeaderImage(_req: Request, res: Response) {
  if (!fs.existsSync(UPLOADS_DIR)) throw new ApiError(404, 'Gorsel yok.');
  const file = fs.readdirSync(UPLOADS_DIR).find((f) => f.startsWith('header.'));
  if (!file) throw new ApiError(404, 'Gorsel yok.');
  res.sendFile(path.join(UPLOADS_DIR, file));
}

// Header gorselini varsayilana dondurur (yuklenen dosyayi siler, ayari temizler).
export async function resetHeaderImage(_req: Request, res: Response) {
  if (fs.existsSync(UPLOADS_DIR)) {
    for (const f of fs.readdirSync(UPLOADS_DIR)) {
      if (f.startsWith('header.')) fs.rmSync(path.join(UPLOADS_DIR, f), { force: true });
    }
  }
  await updateSettings({ [SETTING_KEYS.waHeaderImageUrl]: '' });
  res.json({ url: '' });
}
