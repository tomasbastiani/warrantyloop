export type StaffRole = 'owner' | 'support' | 'technician';

export interface Brand {
  id?: number;
  name: string;
  slug: string;
  logo_url: string | null;
  primary_color: string;
  support_email: string | null;
  support_phone: string | null;
  website: string | null;
  warranty_terms_text: string | null;
  privacy_text: string | null;
  marketing_consent_text: string | null;
  require_receipt: boolean;
  extension_offer_text: string | null;
  extension_offer_url: string | null;
  alert_settings?: { expiry_days: number[] };
  registration_window_days?: number;
  auto_approve?: boolean;
  points_per_registration?: number;
  points_expiry_months?: number;
}

export interface StaffUser {
  id: number;
  name: string;
  email: string;
  role: StaffRole;
  service_center_id: number | null;
  service_center?: { id: number; name: string } | null;
  is_active?: boolean;
}

export interface Buyer {
  id: number;
  email: string;
  name: string | null;
  phone: string | null;
  province: string | null;
  city: string | null;
  privacy_consent_at: string | null;
  marketing_consent: boolean;
  marketing_consent_at: string | null;
}

export interface ServiceCenter {
  id: number;
  name: string;
  address: string | null;
  city: string | null;
  province: string | null;
  phone: string | null;
  email: string | null;
  is_active: boolean;
  technicians_count?: number;
}

export interface ProblemCategory {
  id: number;
  label: string;
  sort_order: number;
  is_active: boolean;
}

export interface ProductModel {
  id: number;
  sku: string;
  name: string;
  category: string | null;
  image_url: string | null;
  description: string | null;
  warranty_months: number;
  launch_date?: string | null;
  serial_validation: 'none' | 'pattern' | 'list';
  serial_pattern?: string | null;
  serial_hint: string | null;
  public_token: string;
  is_registrable?: boolean;
  is_active?: boolean;
  serial_numbers_count?: number;
  warranties_count?: number;
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export const PROVINCES = [
  'Buenos Aires', 'Ciudad Autónoma de Buenos Aires', 'Catamarca', 'Chaco', 'Chubut', 'Córdoba', 'Corrientes',
  'Entre Ríos', 'Formosa', 'Jujuy', 'La Pampa', 'La Rioja', 'Mendoza', 'Misiones', 'Neuquén', 'Río Negro',
  'Salta', 'San Juan', 'San Luis', 'Santa Cruz', 'Santa Fe', 'Santiago del Estero', 'Tierra del Fuego', 'Tucumán',
];

export type WarrantyStatus = 'pending_review' | 'active' | 'rejected' | 'expired' | 'voided';

export interface RecallInfo {
  id: number;
  title: string;
  severity: 'info' | 'important' | 'safety';
  description: string;
  instructions: string;
  status: string;
}

export interface Warranty {
  id: number;
  status: WarrantyStatus;
  serial: string;
  purchase_date: string;
  retailer_name: string | null;
  retailer_city: string | null;
  warranty_start: string;
  warranty_end: string | null;
  days_remaining: number | null;
  total_days: number | null;
  registered_at: string;
  source: string;
  has_receipt: boolean;
  rejection_reason: string | null;
  product_model: { id: number; sku: string; name: string; category: string | null; image_url: string | null; warranty_months: number } | null;
  extensions?: { id: number; months: number; source: string; reference: string | null; notes: string | null; created_at: string }[];
  claims?: { id: number; number: string; status: string; created_at: string }[];
  recall_notices?: { id: number; acknowledged_at: string | null; resolved_at: string | null; recall: RecallInfo | null }[];
  review_flags?: { code: string; label: string }[];
  reviewed_at?: string | null;
  reviewer?: { id: number; name: string } | null;
  buyer?: { id: number; name: string | null; email: string; province: string | null; city: string | null } | null;
  serial_number?: { id: number; batch: string | null; manufactured_at: string | null; status: string } | null;
}

export const WARRANTY_STATUS: Record<WarrantyStatus, { label: string; css: string }> = {
  active: { label: 'Vigente', css: 'ok' },
  pending_review: { label: 'En revisión', css: 'warn' },
  rejected: { label: 'Rechazada', css: 'danger' },
  expired: { label: 'Vencida', css: 'muted' },
  voided: { label: 'Anulada', css: 'muted' },
};

export const EXTENSION_SOURCE: Record<string, string | undefined> = {
  goodwill: 'Cortesía', promo: 'Promoción', points: 'Canje de puntos', purchase_external: 'Compra externa',
};

export interface ClaimMessage {
  id: number;
  author_type: 'buyer' | 'staff';
  author_name: string | null;
  body: string;
  visibility: 'public' | 'internal';
  created_at: string;
}

export interface Claim {
  id: number;
  number: string;
  status: string;
  status_label: string;
  resolution: string | null;
  description: string;
  failure_date: string;
  in_warranty: boolean;
  created_at: string;
  updated_at: string;
  first_response_at: string | null;
  closed_at: string | null;
  problem_category: { id: number; label: string } | null;
  service_center: { id: number; name: string; address: string | null; city: string | null; province: string | null; phone: string | null } | null;
  assigned_user: { id: number; name: string } | null;
  warranty: {
    id: number; serial: string; status: string; purchase_date: string; warranty_start: string; warranty_end: string | null; has_receipt: boolean;
    product_model: { id: number; sku: string; name: string; image_url: string | null } | null;
  } | null;
  buyer: { id: number; name: string | null; email: string; phone: string | null; province: string | null; city: string | null } | null;
  attachments?: { id: number; mime: string; size: number; uploaded_by_type: string; claim_message_id: number | null; created_at: string }[];
  messages?: ClaimMessage[];
  history?: { from_status: string | null; to_status: string; actor_type: string; actor_name: string | null; note: string | null; created_at: string }[];
  allowed_transitions?: string[];
  suggested_service_center_id?: number | null;
}
