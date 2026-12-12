import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import { useRef, useState } from 'react';
import { Text, View } from 'react-native';
import {
  digitsOnly,
  formatCep,
  formatDocument,
  formatPhone,
  isValidDocument,
  type PersonType,
} from '../../../field-shared/brazilianDocument';
import { normalizeBrazilianState } from '../../../field-shared/brazilianStates';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { FormScreenScroll } from '../../../field-shared/components/FormScreenScroll';
import { formatHttpError, laravelFieldErrors } from '../../../field-shared/httpErrors';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { SegmentedPills } from '../../../field-shared/components/SegmentedPills';
import { StateField } from '../../../field-shared/components/StateField';
import { TextField } from '../../../field-shared/components/TextField';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

type CnpjAddress = {
  zip_code?: string;
  street?: string;
  number?: string;
  complement?: string;
  neighborhood?: string;
  city?: string;
  state?: string;
};

type CnpjLookup = {
  legal_name?: string;
  trade_name?: string;
  email?: string;
  phone?: string;
  address?: CnpjAddress;
};

const expectedLength: Record<PersonType, number> = { pf: 11, pj: 14 };

export function ManagerCreateClientScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { client, createClientPartner, bootstrap } = useManagerSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [personType, setPersonType] = useState<PersonType>('pj');
  const [name, setName] = useState('');
  const [tradeName, setTradeName] = useState('');
  const [document, setDocument] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [zipCode, setZipCode] = useState('');
  const [street, setStreet] = useState('');
  const [number, setNumber] = useState('');
  const [complement, setComplement] = useState('');
  const [neighborhood, setNeighborhood] = useState('');
  const [city, setCity] = useState('');
  const [state, setState] = useState('');
  const [busy, setBusy] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [cepHint, setCepHint] = useState('');
  const [documentHint, setDocumentHint] = useState('');
  const lastCep = useRef('');
  const lastCnpj = useRef('');

  const clearField = (key: string) => {
    setFieldErrors((current) => {
      if (!current[key]) {
        return current;
      }
      const next = { ...current };
      delete next[key];
      return next;
    });
  };

  const onTypeChange = (next: PersonType) => {
    setPersonType(next);
    setDocument(formatDocument(document, next));
    setDocumentHint('');
    lastCnpj.current = '';
    clearField('document');
    if (next === 'pf') {
      setTradeName('');
    }
  };

  const onDocumentChange = (raw: string) => {
    const digits = digitsOnly(raw).slice(0, expectedLength[personType]);
    setDocument(formatDocument(digits, personType));
    clearField('document');
    setDocumentHint('');
    if (personType !== 'pj' || digits.length !== 14 || digits === lastCnpj.current) {
      if (personType === 'pf' && digits.length === 11 && !isValidDocument(digits, 'pf')) {
        setFieldErrors((current) => ({ ...current, document: 'CPF inválido.' }));
      }
      if (personType === 'pj' && digits.length === 14 && digits !== lastCnpj.current && !isValidDocument(digits, 'pj')) {
        setFieldErrors((current) => ({ ...current, document: 'CNPJ inválido.' }));
      }
      return;
    }
    if (!isValidDocument(digits, 'pj')) {
      setFieldErrors((current) => ({ ...current, document: 'CNPJ inválido.' }));
      return;
    }
    lastCnpj.current = digits;
    setDocumentHint('Buscando CNPJ…');
    void client
      .get<CnpjLookup>(`/field/mobile/lookups/cnpj/${digits}`)
      .then(({ data }) => {
        if (data.legal_name) {
          setName(data.legal_name);
          clearField('name');
        }
        if (data.trade_name) {
          setTradeName(data.trade_name);
        }
        if (data.email) {
          setEmail(data.email);
          clearField('email');
        }
        if (data.phone) {
          setPhone(formatPhone(data.phone));
          clearField('phone');
        }
        const address = data.address;
        if (address) {
          if (address.zip_code) {
            const zipDigits = digitsOnly(address.zip_code).slice(0, 8);
            lastCep.current = zipDigits;
            setZipCode(formatCep(zipDigits));
            clearField('zip_code');
          }
          if (address.street) {
            setStreet(address.street);
            clearField('street');
          }
          if (address.number) {
            setNumber(String(address.number));
            clearField('number');
          }
          if (address.complement) {
            setComplement(address.complement);
          }
          if (address.neighborhood) {
            setNeighborhood(address.neighborhood);
            clearField('neighborhood');
          }
          if (address.city) {
            setCity(address.city);
            clearField('city');
          }
          if (address.state) {
            setState(normalizeBrazilianState(address.state));
            clearField('state');
          }
        }
        setDocumentHint('Dados preenchidos pela Receita.');
      })
      .catch((error) => {
        setDocumentHint('');
        setFieldErrors((current) => ({
          ...current,
          document: formatHttpError(error, 'CNPJ não encontrado. Preencha manualmente.'),
        }));
      });
  };

  const onCepChange = (raw: string) => {
    const digits = digitsOnly(raw).slice(0, 8);
    setZipCode(formatCep(digits));
    clearField('zip_code');
    if (digits.length !== 8 || digits === lastCep.current) {
      return;
    }
    lastCep.current = digits;
    setCepHint('Buscando endereço…');
    void client
      .get<{ street?: string; neighborhood?: string; city?: string; state?: string }>(`/field/mobile/lookups/cep/${digits}`)
      .then(({ data }) => {
        if (data.street) {
          setStreet(data.street);
        }
        if (data.neighborhood) {
          setNeighborhood(data.neighborhood);
        }
        if (data.city) {
          setCity(data.city);
        }
        if (data.state) {
          setState(normalizeBrazilianState(data.state));
        }
        setCepHint('Endereço preenchido pelo CEP.');
      })
      .catch(() => {
        setCepHint('');
        setFieldErrors((current) => ({ ...current, zip_code: 'CEP não encontrado. Preencha o endereço.' }));
      });
  };

  const submit = async () => {
    const next: Record<string, string> = {};
    if (!name.trim()) {
      next.name = personType === 'pj' ? 'Informe a razão social.' : 'Informe o nome.';
    }
    const documentDigits = digitsOnly(document);
    if (documentDigits.length > 0 && documentDigits.length !== expectedLength[personType]) {
      next.document = personType === 'pj' ? 'Informe o CNPJ completo.' : 'Informe o CPF completo.';
    } else if (documentDigits.length > 0 && !isValidDocument(documentDigits, personType)) {
      next.document = personType === 'pj' ? 'CNPJ inválido.' : 'CPF inválido.';
    }
    if (email.trim() && !email.includes('@')) {
      next.email = 'Informe um e-mail válido.';
    }
    if (state.trim() && state.trim().length !== 2) {
      next.state = 'Use a sigla com 2 letras.';
    }
    setFieldErrors(next);
    if (Object.keys(next).length > 0) {
      return;
    }
    setBusy(true);
    try {
      await createClientPartner({
        type: personType,
        name: name.trim(),
        trade_name: personType === 'pj' ? tradeName.trim() || undefined : undefined,
        document: document.trim() || undefined,
        email: email.trim() || undefined,
        phone: phone.trim() || undefined,
        addresses: zipCode.trim()
          ? [
              {
                zip_code: zipCode.trim(),
                street: street.trim() || undefined,
                number: number.trim() || undefined,
                complement: complement.trim() || undefined,
                neighborhood: neighborhood.trim() || undefined,
                city: city.trim() || undefined,
                state: state.trim().toUpperCase() || undefined,
                is_primary: true,
              },
            ]
          : undefined,
      });
      navigation.goBack();
    } catch (error) {
      const mapped = laravelFieldErrors(error);
      setFieldErrors(
        Object.keys(mapped).length > 0
          ? mapped
          : { name: formatHttpError(error, 'Não foi possível salvar o cliente.') },
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <FieldStackScaffold
      title="Novo cliente"
      subtitle="Cadastro do parceiro"
      onBack={() => navigation.goBack()}
      backLabel="Voltar"
      accentColor={primary}
      footer={
        <PrimaryFooterCTA
          label="Salvar cliente"
          onPress={() => void submit()}
          loading={busy}
          disabled={busy}
          accentColor={primary}
          icon="user-plus"
        />
      }
    >
      <FormScreenScroll>
        <MenuGlassSection title="Identificação">
          <Text style={{ ...typography.label, marginBottom: spacing.sm, color: colors.textSecondary }}>Tipo</Text>
          <SegmentedPills
            options={[
              { value: 'pj', label: 'Pessoa jurídica' },
              { value: 'pf', label: 'Pessoa física' },
            ]}
            value={personType}
            onChange={onTypeChange}
            accentColor={primary}
          />
          <TextField
            label={personType === 'pj' ? 'CNPJ' : 'CPF'}
            value={document}
            onChangeText={onDocumentChange}
            error={fieldErrors.document}
            keyboardType="number-pad"
            editable={!busy}
            placeholder={personType === 'pj' ? '00.000.000/0000-00' : '000.000.000-00'}
          />
          {documentHint ? (
            <Text style={{ ...typography.caption, color: colors.textSecondary }}>{documentHint}</Text>
          ) : null}
          <TextField
            label={personType === 'pj' ? 'Razão social' : 'Nome completo'}
            value={name}
            onChangeText={(value) => {
              setName(value);
              clearField('name');
            }}
            error={fieldErrors.name}
            editable={!busy}
          />
          {personType === 'pj' ? (
            <TextField label="Nome fantasia" value={tradeName} onChangeText={setTradeName} editable={!busy} />
          ) : null}
          <TextField
            label="E-mail"
            value={email}
            onChangeText={(value) => {
              setEmail(value);
              clearField('email');
            }}
            error={fieldErrors.email}
            autoCapitalize="none"
            keyboardType="email-address"
            editable={!busy}
          />
          <TextField
            label="Telefone"
            value={phone}
            onChangeText={(value) => {
              setPhone(formatPhone(value));
              clearField('phone');
            }}
            error={fieldErrors.phone}
            keyboardType="phone-pad"
            editable={!busy}
            placeholder="(00) 00000-0000"
          />
        </MenuGlassSection>
        <MenuGlassSection title="Endereço">
          <TextField
            label="CEP"
            value={zipCode}
            onChangeText={onCepChange}
            error={fieldErrors.zip_code}
            keyboardType="number-pad"
            editable={!busy}
            placeholder="00000-000"
          />
          {cepHint ? (
            <Text style={{ ...typography.caption, color: colors.textSecondary }}>{cepHint}</Text>
          ) : null}
          <TextField
            label="Rua"
            value={street}
            onChangeText={(value) => {
              setStreet(value);
              clearField('street');
            }}
            error={fieldErrors.street}
            editable={!busy}
          />
          <View style={{ flexDirection: 'row', gap: spacing.sm }}>
            <View style={{ width: 110 }}>
              <TextField
                label="Número"
                value={number}
                onChangeText={(value) => {
                  setNumber(value);
                  clearField('number');
                }}
                error={fieldErrors.number}
                editable={!busy}
              />
            </View>
            <View style={{ flex: 1 }}>
              <TextField label="Complemento" value={complement} onChangeText={setComplement} editable={!busy} />
            </View>
          </View>
          <TextField
            label="Bairro"
            value={neighborhood}
            onChangeText={(value) => {
              setNeighborhood(value);
              clearField('neighborhood');
            }}
            error={fieldErrors.neighborhood}
            editable={!busy}
          />
          <TextField
            label="Cidade"
            value={city}
            onChangeText={(value) => {
              setCity(value);
              clearField('city');
            }}
            error={fieldErrors.city}
            editable={!busy}
          />
          <StateField
            value={state}
            error={fieldErrors.state}
            disabled={busy}
            onChange={(code) => {
              setState(code);
              clearField('state');
            }}
          />
        </MenuGlassSection>
      </FormScreenScroll>
    </FieldStackScaffold>
  );
}
