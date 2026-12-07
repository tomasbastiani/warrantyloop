export const CLAIM_STATUS: Record<string, { label: string; css: string } | undefined> = {
  submitted: { label: 'Recibido', css: 'info' },
  in_review: { label: 'En revisión', css: 'warn' },
  approved: { label: 'Aprobado', css: 'ok' },
  rejected: { label: 'Rechazado', css: 'danger' },
  in_repair: { label: 'En reparación', css: 'warn' },
  ready: { label: 'Listo para retirar', css: 'ok' },
  closed: { label: 'Cerrado', css: 'muted' },
};

export const CLAIM_FLOW = ['submitted', 'in_review', 'approved', 'in_repair', 'ready', 'closed'];

export const RESOLUTION_LABEL: Record<string, string> = {
  repair: 'Reparación', replacement: 'Reemplazo', refund: 'Reintegro', rejected: 'Rechazado', out_of_warranty_quote: 'Presupuesto fuera de garantía',
};
