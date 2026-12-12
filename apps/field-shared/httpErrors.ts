import axios from 'axios';
import { Platform } from 'react-native';

function sanitizeServerMessage(message: string): string {
  if (/SQLSTATE\[|Base table or view not found|doesn't exist/i.test(message)) {
    return 'Não foi possível atualizar os dados. Avise o administrador.';
  }
  if (message.length > 280) {
    return `${message.slice(0, 277)}…`;
  }
  return message;
}

export function laravelFieldErrors(error: unknown): Record<string, string> {
  if (!axios.isAxiosError(error)) {
    return {};
  }
  const errors = (error.response?.data as { errors?: Record<string, string[] | string> } | undefined)?.errors;
  if (!errors) {
    return {};
  }
  const mapped: Record<string, string> = {};
  for (const [key, value] of Object.entries(errors)) {
    const first = Array.isArray(value) ? value[0] : value;
    if (typeof first === 'string' && first) {
      mapped[key] = first;
    }
  }
  return mapped;
}

export function formatHttpError(error: unknown, fallback = 'Erro de comunicação com o servidor.'): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    if (data?.message) {
      return sanitizeServerMessage(data.message);
    }
    if (data?.errors) {
      const first = Object.values(data.errors).flat()[0];
      if (first) {
        return first;
      }
    }
    if (error.response?.status === 401) {
      return 'Sessão inválida ou credenciais incorretas.';
    }
    if (error.response?.status === 422) {
      return 'Dados inválidos. Verifique permissões e vínculo de colaborador.';
    }
    if (error.code === 'ERR_NETWORK') {
      if (Platform.OS === 'web') {
        return 'Sem rede ou CORS bloqueado. Use npm run web:demo com Sail em localhost e tenant demo.';
      }

      return 'Sem conexão com o servidor. Confira o Wi-Fi e tente de novo.';
    }
  }

  return fallback;
}
