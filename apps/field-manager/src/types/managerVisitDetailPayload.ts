import type { CompletionChecklistItem } from '../../../field-shared/components/VisitTransitionSheet';

type StatusEvent = {
  id: string;
  from_status?: string | null;
  to_status?: string;
  created_at?: string;
};

export type ManagerVisitDetail = {
  id: string;
  status: string;
  sequence?: number;
  scheduled_at?: string;
  responsible_technician_id?: string | null;
  technician_name?: string | null;
  client_name?: string | null;
  customer_email?: string | null;
  activity_type?: { name?: string; color?: string | null };
  service_order?: { id?: string; number?: string; notes?: string | null; status?: string };
  address?: Record<string, unknown>;
  address_label?: string | null;
  sla_dispatch_due_at?: string | null;
  sla_on_site_due_at?: string | null;
  signed_at?: string | null;
  impediment_notes?: string | null;
  status_events?: StatusEvent[];
  responsible_technician?: { id?: string; partner?: { name?: string } };
};

type FormSubmissionRow = {
  id: string;
  template_name?: string | null;
  context?: string;
  answers?: Record<string, unknown>;
  created_at?: string;
};

type PendingRow = {
  id: string;
  title: string;
  description?: string | null;
  status?: string;
  due_at?: string | null;
};

export type ManagerVisitExpenseRow = {
  id: string;
  amount: number;
  description?: string | null;
  status?: string;
  has_receipt?: boolean;
  receipt_image?: string | null;
  created_at?: string;
};

export type ManagerVisitDetailPayload = {
  data: ManagerVisitDetail;
  transition_statuses?: string[];
  transition_labels?: Record<string, string>;
  completion_checklist?: CompletionChecklistItem[];
  execution?: {
    form_submissions?: FormSubmissionRow[];
    pendings?: PendingRow[];
    attachments?: { id: string; caption?: string | null; mime?: string; created_at?: string }[];
    comments?: { id: string; body: string; user_name?: string | null; created_at?: string }[];
    expenses?: ManagerVisitExpenseRow[];
  };
};
