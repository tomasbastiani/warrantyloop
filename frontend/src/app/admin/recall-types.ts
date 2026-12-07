export interface RecallCriteria {
  product_model_ids?: number[];
  batches?: string[];
  serial_from?: string;
  serial_to?: string;
  manufactured_from?: string;
  manufactured_to?: string;
}

export interface RecallStats {
  total: number;
  sent: number;
  seen: number;
  acknowledged: number;
  resolved: number;
}

export interface Recall {
  id: number;
  title: string;
  description: string;
  instructions: string;
  severity: 'info' | 'important' | 'safety';
  status: 'draft' | 'published' | 'closed';
  criteria: RecallCriteria;
  published_at: string | null;
  closed_at: string | null;
  created_at: string;
  stats: RecallStats | null;
  counts?: { warranties: number; buyers: number };
}

export const SEVERITY: Record<string, { label: string; css: string } | undefined> = {
  info: { label: 'Informativo', css: 'info' },
  important: { label: 'Importante', css: 'warn' },
  safety: { label: 'Seguridad', css: 'danger' },
};

export const RECALL_STATUS: Record<string, { label: string; css: string } | undefined> = {
  draft: { label: 'Borrador', css: 'muted' },
  published: { label: 'Publicado', css: 'ok' },
  closed: { label: 'Cerrado', css: 'muted' },
};
