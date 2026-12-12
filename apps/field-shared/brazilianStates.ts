/** Mesma lista de `resources/js/config/brazilianStates.js`. */
export const brazilianStates = [
  { code: 'AC', label: 'Acre' },
  { code: 'AL', label: 'Alagoas' },
  { code: 'AP', label: 'Amapá' },
  { code: 'AM', label: 'Amazonas' },
  { code: 'BA', label: 'Bahia' },
  { code: 'CE', label: 'Ceará' },
  { code: 'DF', label: 'Distrito Federal' },
  { code: 'ES', label: 'Espírito Santo' },
  { code: 'GO', label: 'Goiás' },
  { code: 'MA', label: 'Maranhão' },
  { code: 'MT', label: 'Mato Grosso' },
  { code: 'MS', label: 'Mato Grosso do Sul' },
  { code: 'MG', label: 'Minas Gerais' },
  { code: 'PA', label: 'Pará' },
  { code: 'PB', label: 'Paraíba' },
  { code: 'PR', label: 'Paraná' },
  { code: 'PE', label: 'Pernambuco' },
  { code: 'PI', label: 'Piauí' },
  { code: 'RJ', label: 'Rio de Janeiro' },
  { code: 'RN', label: 'Rio Grande do Norte' },
  { code: 'RS', label: 'Rio Grande do Sul' },
  { code: 'RO', label: 'Rondônia' },
  { code: 'RR', label: 'Roraima' },
  { code: 'SC', label: 'Santa Catarina' },
  { code: 'SP', label: 'São Paulo' },
  { code: 'SE', label: 'Sergipe' },
  { code: 'TO', label: 'Tocantins' },
] as const;

export function brazilianStateLabel(code?: string | null): string {
  const found = brazilianStates.find((state) => state.code === (code ?? '').trim().toUpperCase());
  return found ? `${found.code} - ${found.label}` : '';
}

/** Aceita sigla ou nome vindo do CEP/CNPJ e devolve a sigla da lista. */
export function normalizeBrazilianState(value?: string | null): string {
  const raw = (value ?? '').trim();
  if (!raw) {
    return '';
  }
  const upper = raw.toUpperCase();
  const byCode = brazilianStates.find((state) => state.code === upper);
  if (byCode) {
    return byCode.code;
  }
  const byLabel = brazilianStates.find((state) => state.label.toLowerCase() === raw.toLowerCase());
  return byLabel?.code ?? '';
}
