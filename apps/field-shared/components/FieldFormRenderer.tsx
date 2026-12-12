import { Image, Pressable, Switch, Text, View } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { Button } from './Button';
import { DateTimeField } from './DateTimeField';
import { GlassChrome } from './GlassSurface';
import { FieldError, TextField } from './TextField';

export type FormFieldSchema = {
  key?: string;
  type?: string;
  label?: string;
  required?: boolean;
  options?: string[];
};

type Props = {
  schema: FormFieldSchema[];
  answers: Record<string, unknown>;
  disabled?: boolean;
  accentColor?: string;
  errors?: Record<string, string>;
  onChange: (key: string, value: unknown) => void;
  onCapturePhoto?: () => Promise<string | null>;
  onCaptureSignature?: () => Promise<string | null>;
};

function isDataUrl(value: unknown): value is string {
  return typeof value === 'string' && value.startsWith('data:');
}

function FieldLabel({ label, required, invalid }: { label: string; required?: boolean; invalid?: boolean }) {
  return (
    <Text style={{ ...typography.label, marginBottom: spacing.xs, color: invalid ? colors.danger : colors.text }}>
      {label}
      {required ? <Text style={{ color: colors.danger }}> *</Text> : null}
    </Text>
  );
}

export function FieldFormRenderer({
  schema,
  answers,
  disabled,
  accentColor = colors.primary,
  errors,
  onChange,
  onCapturePhoto,
  onCaptureSignature,
}: Props) {
  return (
    <>
      {schema.map((field, index) => {
        const key = field.key ?? '';
        if (!key) {
          return null;
        }
        const label = field.label ?? key;
        const message = errors?.[key];
        const type = field.type ?? 'text';
        const blockTop = index === 0 ? 0 : spacing.md;

        if (type === 'boolean') {
          return (
            <View key={key} style={{ marginTop: blockTop }}>
              <GlassChrome
                style={{
                  flexDirection: 'row',
                  alignItems: 'center',
                  justifyContent: 'space-between',
                  padding: spacing.md,
                  borderRadius: radius.lg,
                  borderWidth: message ? 2 : 0,
                  borderColor: message ? colors.danger : 'transparent',
                  ...shadow.card,
                }}
              >
                <Text style={{ ...typography.body, flex: 1, paddingRight: spacing.sm, color: message ? colors.danger : colors.text }}>{label}</Text>
                <Switch
                  value={Boolean(answers[key])}
                  disabled={disabled}
                  trackColor={{ true: accentColor, false: colors.borderSubtle }}
                  onValueChange={(value) => onChange(key, value)}
                />
              </GlassChrome>
              <FieldError message={message} />
            </View>
          );
        }

        if (type === 'photo') {
          const preview = answers[key];
          return (
            <View key={key} style={{ marginTop: blockTop }}>
              <FieldLabel label={label} required={field.required} invalid={Boolean(message)} />
              {isDataUrl(preview) ? (
                <Image
                  source={{ uri: preview }}
                  style={{
                    width: '100%',
                    height: 180,
                    borderRadius: radius.lg,
                    backgroundColor: colors.surfaceMuted,
                  }}
                  resizeMode="cover"
                />
              ) : (
                <GlassChrome
                  style={{
                    height: 120,
                    borderRadius: radius.lg,
                    alignItems: 'center',
                    justifyContent: 'center',
                    ...shadow.card,
                  }}
                >
                  <Text style={{ ...typography.caption, color: colors.textMuted }}>Nenhuma foto anexada</Text>
                </GlassChrome>
              )}
              <View style={{ marginTop: spacing.sm, gap: spacing.sm }}>
                <Button
                  label={isDataUrl(preview) ? 'Trocar foto' : 'Anexar foto'}
                  variant="secondary"
                  disabled={disabled || !onCapturePhoto}
                  fullWidth
                  onPress={async () => {
                    if (!onCapturePhoto) {
                      return;
                    }
                    const dataUrl = await onCapturePhoto();
                    if (dataUrl) {
                      onChange(key, dataUrl);
                    }
                  }}
                />
                {isDataUrl(preview) ? (
                  <Button label="Remover foto" variant="ghost" disabled={disabled} fullWidth onPress={() => onChange(key, '')} />
                ) : null}
              </View>
              <FieldError message={message} />
            </View>
          );
        }

        if (type === 'select' && (field.options?.length ?? 0) > 0) {
          const current = String(answers[key] ?? '');
          return (
            <View key={key} style={{ marginTop: blockTop }}>
              <FieldLabel label={label} required={field.required} invalid={Boolean(message)} />
              <View style={{ gap: spacing.xs }}>
                {field.options!.map((opt) => (
                  <Pressable
                    key={opt}
                    disabled={disabled}
                    onPress={() => onChange(key, opt)}
                    style={{
                      padding: spacing.sm,
                      borderRadius: radius.md,
                      borderWidth: message ? 2 : 1,
                      borderColor: message ? colors.danger : current === opt ? accentColor : colors.borderSubtle,
                      backgroundColor: current === opt ? `${accentColor}22` : colors.surface,
                    }}
                  >
                    <Text style={typography.body}>{opt}</Text>
                  </Pressable>
                ))}
              </View>
              <FieldError message={message} />
            </View>
          );
        }

        if (type === 'signature') {
          const hasSig = isDataUrl(answers[key]);
          return (
            <View key={key} style={{ marginTop: blockTop }}>
              <FieldLabel label={label} required={field.required} invalid={Boolean(message)} />
              {hasSig ? (
                <Image
                  source={{ uri: String(answers[key]) }}
                  style={{
                    width: '100%',
                    height: 96,
                    borderRadius: radius.lg,
                    backgroundColor: colors.surfaceMuted,
                    borderWidth: 2,
                    borderColor: colors.ink,
                  }}
                  resizeMode="contain"
                />
              ) : (
                <GlassChrome
                  style={{
                    height: 88,
                    borderRadius: radius.lg,
                    alignItems: 'center',
                    justifyContent: 'center',
                    borderWidth: message ? 2 : 1,
                    borderColor: message ? colors.danger : colors.borderSubtle,
                    borderStyle: 'dashed',
                    ...shadow.card,
                  }}
                >
                  <Text style={{ ...typography.caption, color: colors.textMuted }}>Assinatura pendente</Text>
                </GlassChrome>
              )}
              <View style={{ marginTop: spacing.sm }}>
                <Button
                  label={hasSig ? 'Refazer assinatura' : 'Coletar assinatura'}
                  variant="secondary"
                  disabled={disabled || !onCaptureSignature}
                  fullWidth
                  onPress={() => {
                    void (async () => {
                      const dataUrl = await onCaptureSignature?.();
                      if (dataUrl) {
                        onChange(key, dataUrl);
                      }
                    })();
                  }}
                />
              </View>
              <FieldError message={message} />
            </View>
          );
        }

        if (type === 'date' || type === 'time' || type === 'datetime') {
          return (
            <View key={key} style={{ marginTop: blockTop }}>
              <DateTimeField
                label={label + (field.required ? ' *' : '')}
                mode={type}
                value={String(answers[key] ?? '')}
                error={message}
                disabled={disabled}
                onChange={(next) => onChange(key, next)}
              />
            </View>
          );
        }

        return (
          <View key={key} style={{ marginTop: blockTop }}>
            <TextField
              label={label + (field.required ? ' *' : '')}
              value={String(answers[key] ?? '')}
              error={message}
              editable={!disabled}
              onChangeText={(text) => onChange(key, text)}
              keyboardType={
                type === 'number' || type === 'money' ? 'decimal-pad' : type === 'cpf_cnpj' ? 'number-pad' : 'default'
              }
              multiline={type === 'textarea'}
              style={type === 'textarea' ? { minHeight: 96, textAlignVertical: 'top' } : undefined}
              placeholder={type === 'money' ? '0,00' : type === 'cpf_cnpj' ? 'CPF ou CNPJ' : undefined}
            />
          </View>
        );
      })}
    </>
  );
}
