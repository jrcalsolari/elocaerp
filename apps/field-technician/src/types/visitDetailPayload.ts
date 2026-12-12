import type { CompletionChecklistItem } from '../../../field-shared/components/VisitTransitionSheet';
import type { FormFieldSchema } from '../../../field-shared/components/FieldFormRenderer';

export type VisitFormTemplate = {
  id: string;
  name: string;
  schema?: FormFieldSchema[];
  answers?: Record<string, unknown> | null;
};

export type FieldVisitDetail = {
  id: string;
  status: string;
  scheduled_at?: string;
  is_next_in_agenda?: boolean;
  signed_at?: string | null;
  customer_signature?: string | null;
  client_name?: string | null;
  customer_email?: string | null;
  service_order?: { number?: string };
  activity_type?: { name?: string; color?: string | null };
  address?: {
    street?: string | null;
    number?: string | null;
    district?: string | null;
    city?: string | null;
    latitude?: number | null;
    longitude?: number | null;
  };
};

export type VisitDetailPayload = {
  data: FieldVisitDetail;
  transition_statuses?: string[];
  transition_labels?: Record<string, string>;
  form_templates?: VisitFormTemplate[];
  completion_checklist?: CompletionChecklistItem[];
};
