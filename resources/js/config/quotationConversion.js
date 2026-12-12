import { addCalendarDays, toCalendarDateInput } from '@/utils/datetime';

export const BILLING_FREQUENCY_OPTIONS = [
    { value: '1 day', label: 'A cada 1 dia' },
    { value: '7 days', label: 'A cada 7 dias' },
    { value: '15 days', label: 'A cada 15 dias' },
    { value: '20 days', label: 'A cada 20 dias' },
    { value: '1 month', label: 'A cada 1 mês' },
    { value: '2 months', label: 'A cada 2 meses' },
    { value: '3 months', label: 'A cada 3 meses' },
    { value: '6 months', label: 'A cada 6 meses' },
    { value: '1 year', label: 'A cada 1 ano' },
];

export const BILLING_REPEAT_MODE_OPTIONS = [
    { value: 'forever', label: 'Para sempre' },
    { value: 'until_date', label: 'Até a data' },
    { value: 'count', label: 'Algumas vezes' },
];

export const INVOICE_DAYS_BEFORE_OPTIONS = [
    { value: 0, label: 'No dia do vencimento' },
    { value: 1, label: '1 dia antes do vencimento' },
    { value: 3, label: '3 dias antes do vencimento' },
    { value: 5, label: '5 dias antes do vencimento' },
    { value: 7, label: 'Uma semana antes do vencimento' },
    { value: 10, label: '10 dias antes do vencimento' },
    { value: 15, label: '15 dias antes do vencimento' },
];

export const BILLING_EMAIL_MODE_OPTIONS = [
    { value: 'none', label: 'Não enviar e-mail' },
    { value: 'reminder_and_boleto', label: 'Enviar lembrete de pagamento e boleto' },
    { value: 'reminder_only', label: 'Enviar somente o lembrete de pagamento' },
];

export function addDaysIso(dateStr, days) {
    return addCalendarDays(dateStr, days);
}

export function todayIso() {
    return toCalendarDateInput();
}

export function defaultQuotationConversionValues() {
    const today = todayIso();

    return {
        start_date: today,
        end_date: addDaysIso(today, 30),
        billing_next_due_date: addDaysIso(today, 30),
        invoice_generate_days_before: 5,
        billing_frequency: '1 month',
        billing_repeat_mode: 'forever',
        billing_repeat_until: '',
        billing_repeat_count: 12,
        billing_email_mode: 'none',
        generate_first_invoice: true,
        payment_method_id: '',
        payment_terms: 'cash',
        installments_count: 2,
        cost_center_id: '',
        chart_of_account_id: '',
    };
}
