import { LookupSearchField, type LookupOption } from '../../../field-shared/components/LookupSearchField';

export type ManagerLookupOption = LookupOption;

type Props = {
  label: string;
  placeholder?: string;
  value: ManagerLookupOption | null;
  onChange: (option: ManagerLookupOption | null) => void;
  onSearch: (query: string) => Promise<ManagerLookupOption[]>;
  minChars?: number;
  disabled?: boolean;
  error?: string;
};

/** Alias local — UI compartilhada com o app técnico. */
export function ManagerLookupPicker(props: Props) {
  return <LookupSearchField {...props} />;
}
