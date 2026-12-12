import type { AxiosInstance } from 'axios';
import { Share } from 'react-native';
import { serviceOrderLabel } from './fieldStatusCatalog';
import { formatHttpError } from './httpErrors';

export async function shareVisitTrackingLink(
  client: AxiosInstance,
  visitId: string,
): Promise<string | null> {
  try {
    const { data } = await client.get<{
      url: string;
      service_order_number?: string | null;
    }>(`/field/visits/${visitId}/tracking-link`);

    const label = data.service_order_number ? serviceOrderLabel(data.service_order_number) : 'sua visita';
    const message = `Acompanhe ${label} em tempo real: ${data.url}`;

    await Share.share({
      message,
      url: data.url,
      title: 'Acompanhamento de visita',
    });

    return null;
  } catch (error) {
    return formatHttpError(error, 'Não foi possível gerar o link de acompanhamento.');
  }
}

export type CustomerNoticeReceipt = {
  error: string | null;
  email: string | null;
  message: string | null;
};

export async function notifyCustomerEnRoute(
  client: AxiosInstance,
  visitId: string,
): Promise<CustomerNoticeReceipt> {
  try {
    const { data } = await client.post<{ message: string; email?: string }>(
      `/field/visits/${visitId}/en-route-share`,
    );

    return { error: null, email: data.email ?? null, message: data.message };
  } catch (error) {
    return {
      error: formatHttpError(error, 'Não foi possível enviar o e-mail ao cliente.'),
      email: null,
      message: null,
    };
  }
}

export async function shareMapsUrl(mapsUrl: string, contextLabel?: string): Promise<void> {
  const message = contextLabel
    ? `${contextLabel}\n${mapsUrl}`
    : `Local do atendimento: ${mapsUrl}`;

  await Share.share({ message, url: mapsUrl, title: 'Localização' });
}
