import axios from 'axios';
import { Platform } from 'react-native';
import { API_BASE, managerApiHeaders } from '../../../field-shared';

type OpenOptions = {
  token: string;
  saleId: string;
  onError: (message: string) => void;
};

function parseAxiosPlainError(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data;
    if (typeof data === 'string' && data.trim().length > 0) {
      return data.trim();
    }
  }
  return fallback;
}

/**
 * DANFE acima do limite de resposta do Lambda vem como JSON com a URL
 * assinada do bucket temporário, que se baixa sem o token da API.
 */
function signedUrlFrom(contentType: string | undefined, body: string): string | null {
  if (!contentType || !contentType.toLowerCase().includes('json')) {
    return null;
  }
  try {
    const payload = JSON.parse(body) as { url?: unknown };
    return typeof payload.url === 'string' && payload.url.length > 0 ? payload.url : null;
  } catch {
    return null;
  }
}

function headerValue(headers: Record<string, string> | undefined, name: string): string | undefined {
  if (!headers) {
    return undefined;
  }
  const key = Object.keys(headers).find((candidate) => candidate.toLowerCase() === name);
  return key ? headers[key] : undefined;
}

export async function openSaleNfeDanfe({ token, saleId, onError }: OpenOptions): Promise<void> {
  const url = `${API_BASE}/commercial-documents/${saleId}/nfe/danfe`;
  const headers = {
    ...managerApiHeaders({ Accept: 'application/json, application/pdf' }),
    Authorization: `Bearer ${token}`,
  };

  try {
    if (Platform.OS !== 'web') {
      const FileSystem = await import('expo-file-system');
      const { shareAsync, isAvailableAsync } = await import('expo-sharing');
      const path = `${FileSystem.cacheDirectory}danfe-${saleId}.pdf`;
      let download = await FileSystem.downloadAsync(url, path, { headers });
      if (download.status !== 200) {
        onError('Não foi possível baixar a DANFE.');
        return;
      }
      const contentType = download.mimeType ?? headerValue(download.headers, 'content-type');
      if (contentType?.toLowerCase().includes('json')) {
        const signedUrl = signedUrlFrom(contentType, await FileSystem.readAsStringAsync(download.uri));
        if (!signedUrl) {
          onError('Não foi possível baixar a DANFE.');
          return;
        }
        download = await FileSystem.downloadAsync(signedUrl, path);
        if (download.status !== 200) {
          onError('Não foi possível baixar a DANFE.');
          return;
        }
      }
      if (await isAvailableAsync()) {
        await shareAsync(download.uri, { mimeType: 'application/pdf', UTI: 'com.adobe.pdf' });
      } else {
        onError('Compartilhamento não disponível neste dispositivo.');
      }
      return;
    }

    const response = await axios.get<ArrayBuffer>(url, {
      headers,
      responseType: 'arraybuffer',
      validateStatus: (status) => status < 500,
    });

    if (response.status !== 200) {
      const text = new TextDecoder().decode(response.data);
      onError(text.trim() || 'Não foi possível abrir a DANFE.');
      return;
    }

    const contentType = String(response.headers['content-type'] ?? '');
    if (contentType.toLowerCase().includes('json')) {
      const signedUrl = signedUrlFrom(contentType, new TextDecoder().decode(response.data));
      if (!signedUrl || !window.open(signedUrl, '_blank', 'noopener,noreferrer')) {
        onError(signedUrl ? 'Permita pop-ups para visualizar a DANFE.' : 'Não foi possível abrir a DANFE.');
      }
      return;
    }

    const blob = new Blob([response.data], { type: 'application/pdf' });
    const objectUrl = URL.createObjectURL(blob);
    const opened = window.open(objectUrl, '_blank', 'noopener,noreferrer');
    if (!opened) {
      onError('Permita pop-ups para visualizar a DANFE.');
      URL.revokeObjectURL(objectUrl);
      return;
    }
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60_000);
  } catch (error) {
    onError(parseAxiosPlainError(error, 'Não foi possível abrir a DANFE.'));
  }
}
