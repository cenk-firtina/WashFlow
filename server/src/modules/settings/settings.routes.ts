import express, { Router } from 'express';
import { asyncHandler } from '../../lib/http';
import { requireAuth, requireRole } from '../../middleware/auth';
import * as controller from './settings.controller';

const router = Router();

// Public: template header gorseli (Meta + panel onizleme auth olmadan ceker).
router.get('/header-image', asyncHandler(controller.serveHeaderImage));

router.use(requireAuth);
router.get('/', asyncHandler(controller.getAll));
router.patch('/', requireRole('ADMIN'), asyncHandler(controller.update));
// Gorsel yukleme base64 ile gelir; global 1mb limitini bu rota icin yukseltiriz.
router.post('/header-image', requireRole('ADMIN'), express.json({ limit: '8mb' }), asyncHandler(controller.uploadHeaderImage));
router.delete('/header-image', requireRole('ADMIN'), asyncHandler(controller.resetHeaderImage));

export default router;
