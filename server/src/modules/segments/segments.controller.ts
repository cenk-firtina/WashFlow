import { Request, Response } from 'express';
import { z } from 'zod';
import { ApiError } from '../../lib/http';
import { prisma } from '../../lib/prisma';

const upsertSchema = z.object({
  code: z.string().min(1, 'Kod zorunlu.').max(40).transform((s) => s.trim().toUpperCase()),
  label: z.string().min(1, 'Etiket zorunlu.').max(60),
  sortOrder: z.number().int().optional(),
  active: z.boolean().optional(),
});

// Segmentleri dondurur: once siralama, sonra kod.
export async function list(req: Request, res: Response) {
  const includeInactive = req.query.all === 'true';
  const segments = await prisma.vehicleSegment.findMany({
    where: includeInactive ? {} : { active: true },
    orderBy: [{ sortOrder: 'asc' }, { code: 'asc' }],
  });
  res.json(segments);
}

export async function create(req: Request, res: Response) {
  const data = upsertSchema.parse(req.body);
  res.status(201).json(await prisma.vehicleSegment.create({ data }));
}

export async function update(req: Request, res: Response) {
  const data = upsertSchema.partial().parse(req.body);
  res.json(await prisma.vehicleSegment.update({ where: { id: Number(req.params.id) }, data }));
}

// Kalici silme. Araclarda kullaniliyorsa engeller (kodu koda bagli araclar
// yetim kalmasin); bu durumda pasiflestirme (PATCH active:false) onerilir.
export async function remove(req: Request, res: Response) {
  const id = Number(req.params.id);
  const seg = await prisma.vehicleSegment.findUnique({ where: { id } });
  if (!seg) throw new ApiError(404, 'Segment bulunamadi.');

  const inUse = await prisma.vehicle.count({ where: { segment: seg.code } });
  if (inUse > 0) {
    throw new ApiError(409, `Bu segment ${inUse} araçta kullanılıyor; silmek yerine pasifleştirin.`);
  }

  await prisma.vehicleSegment.delete({ where: { id } });
  res.status(204).end();
}
