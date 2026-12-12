import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { useEffect, useMemo, useState } from 'react';
import { ScrollView, Text, View } from 'react-native';
import {
  colors,
  DetailFactGrid,
  formatHttpError,
  formatRecordDate,
  formatRecordMoney,
  RecordDetailHero,
  recordText,
  spacing,
  typography,
} from '../../../field-shared';
import type { DetailFact } from '../../../field-shared/components/DetailFactGrid';
import { DetailSection } from '../../../field-shared/components/DetailSection';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

export function FinancialTitleDetailScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'FinancialTitleDetail'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadFinancialTitle } = useManagerSession();
  const accent = colors.primary;

  const [title, setTitle] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    setLoading(true);
    void loadFinancialTitle(route.params.id)
      .then(setTitle)
      .catch((reason) => setError(formatHttpError(reason, 'Não foi possível abrir o título.')))
      .finally(() => setLoading(false));
  }, [loadFinancialTitle, route.params.id]);

  const paymentMethod = title?.payment_method as { name?: string } | undefined;
  const paymentMethodName = recordText(title?.payment_method_name ?? paymentMethod?.name);
  const partner = title?.partner as { name?: string; document?: string | null; email?: string | null } | undefined;

  const partnerName = recordText(title?.partner_name ?? partner?.name);
  const description = recordText(title?.description, partnerName !== '—' ? partnerName : 'Título financeiro');

  const scheduleFacts = useMemo((): DetailFact[] => {
    if (!title) {
      return [];
    }
    return [
      { label: 'Emissão', value: formatRecordDate(title.issue_date), icon: 'calendar-day' },
      { label: 'Vencimento', value: formatRecordDate(title.due_date), icon: 'calendar-xmark' },
      { label: 'Competência', value: formatRecordDate(title.competence_date), icon: 'calendar-check' },
      {
        label: 'Parcela',
        value:
          title.installment && title.installments_total
            ? `${title.installment} / ${title.installments_total}`
            : recordText(title.installment),
        icon: 'list-ol',
      },
    ];
  }, [title]);

  const amountFacts = useMemo((): DetailFact[] => {
    if (!title) {
      return [];
    }
    return [
      { label: 'Valor líquido', value: formatRecordMoney(title.amount), icon: 'coins' },
      { label: 'Valor bruto', value: formatRecordMoney(title.gross_amount), icon: 'money-bill' },
      { label: 'Pago', value: formatRecordMoney(title.paid_amount), icon: 'circle-check' },
      { label: 'Juros', value: formatRecordMoney(title.interest_amount), icon: 'percent' },
      { label: 'Desconto', value: formatRecordMoney(title.discount_amount), icon: 'tags' },
      { label: 'Retenções', value: formatRecordMoney(title.withholding_amount), icon: 'hand-holding-dollar' },
    ];
  }, [title]);

  const referenceFacts = useMemo((): DetailFact[] => {
    if (!title) {
      return [];
    }
    return [
      { label: 'Parceiro', value: partnerName, icon: 'user' },
      { label: 'Documento parceiro', value: recordText(partner?.document), icon: 'id-card' },
      { label: 'E-mail', value: recordText(partner?.email), icon: 'envelope' },
      { label: 'Conta contábil', value: recordText(title.chart_of_account_name), icon: 'book' },
      { label: 'Forma de pagamento', value: paymentMethodName, icon: 'credit-card' },
      { label: 'Tipo', value: recordText(title.type_label ?? title.type), icon: 'tags' },
    ];
  }, [title, partner, partnerName, paymentMethodName]);

  const openBalance = useMemo(() => {
    if (!title) {
      return '—';
    }
    const amount = Number(title.amount ?? 0);
    const paid = Number(title.paid_amount ?? 0);
    if (Number.isNaN(amount) || Number.isNaN(paid)) {
      return formatRecordMoney(title.amount);
    }
    return formatRecordMoney(Math.max(0, amount - paid));
  }, [title]);

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader title={route.params.title ?? 'Título'} onBack={() => navigation.goBack()} accent={accent} />
      <ScrollView contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom }}>
        {loading ? <VisitListSkeleton rows={3} /> : null}
        {error ? <Text style={{ ...typography.body, color: colors.danger }}>{error}</Text> : null}
        {title ? (
          <>
            <RecordDetailHero
              accentColor={accent}
              icon={String(title.type) === 'payable' ? 'arrow-trend-down' : 'arrow-trend-up'}
              eyebrow={recordText(title.type_label ?? title.type, 'Financeiro')}
              title={description}
              subtitle={partnerName !== '—' ? partnerName : undefined}
              statusLabel={title.status_label ? String(title.status_label) : undefined}
              statusTone={title.status_tone as string | undefined}
              metrics={[
                { label: 'Valor', value: formatRecordMoney(title.amount), emphasize: true },
                { label: 'Vencimento', value: formatRecordDate(title.due_date) },
                { label: 'Em aberto', value: openBalance },
              ]}
            />

            <DetailSection title="Datas">
              <DetailFactGrid facts={scheduleFacts} />
            </DetailSection>

            <DetailSection title="Valores">
              <DetailFactGrid facts={amountFacts} />
            </DetailSection>

            <DetailSection title="Referências">
              <DetailFactGrid facts={referenceFacts} />
            </DetailSection>

            {title.notes ? (
              <DetailSection title="Observações">
                <Text style={typography.body}>{String(title.notes)}</Text>
              </DetailSection>
            ) : null}
          </>
        ) : null}
      </ScrollView>
    </ScreenScaffold>
  );
}
