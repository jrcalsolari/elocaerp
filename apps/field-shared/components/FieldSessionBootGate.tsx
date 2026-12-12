import type { ReactNode } from 'react';
import { FieldBootstrapScreen } from './FieldBootstrapScreen';

type Props = {
  hydrating: boolean;
  error: string;
  bootstrap: { company_name?: string; logo_url?: string | null; theme?: { primary?: string } } | null;
  onRetry: () => void;
  children: ReactNode;
};

export function FieldSessionBootGate({ hydrating, error, bootstrap, onRetry, children }: Props) {
  if (hydrating) {
    return (
      <FieldBootstrapScreen message="Sincronizando dados da empresa…" bootstrap={bootstrap} />
    );
  }

  if (error && !bootstrap) {
    return (
      <FieldBootstrapScreen bootstrap={bootstrap} variant="error" errorMessage={error} onRetry={onRetry} />
    );
  }

  return <>{children}</>;
}
