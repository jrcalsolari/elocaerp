import { useRef, useState } from 'react';
import { Modal, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import SignatureCanvas from 'react-native-signature-canvas';
import { Button } from '../../../field-shared/components/Button';
import { GlassChrome } from '../../../field-shared/components/GlassSurface';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { SheetHandle } from '../../../field-shared/components/SheetHandle';
import { useFieldHaptics } from '../../../field-shared/hooks/useFieldHaptics';
import { colors, radius, shadow, spacing, typography } from '../../../field-shared/theme/tokens';

type Props = {
  visible: boolean;
  title?: string;
  onDismiss: () => void;
  onConfirm: (dataUrl: string) => void;
};

const signaturePadWebStyle = `
  .m-signature-pad { box-shadow: none; border: none; margin: 0; height: 100%; }
  .m-signature-pad--body { border: none; position: absolute; left: 0; right: 0; top: 0; bottom: 0; }
  .m-signature-pad--footer { display: none; }
  body, html { background: #ffffff; height: 100%; margin: 0; }
  canvas { background: #ffffff; }
`;

export function SignatureCaptureModal({ visible, title = 'Assinatura do cliente', onDismiss, onConfirm }: Props) {
  const ref = useRef<SignatureCanvas>(null);
  const [empty, setEmpty] = useState(true);
  const insets = useSafeAreaInsets();
  const haptics = useFieldHaptics();

  const handleOk = (signature: string) => {
    if (!signature || signature.endsWith(',')) {
      setEmpty(true);
      return;
    }
    void haptics.success();
    onConfirm(signature.startsWith('data:') ? signature : `data:image/png;base64,${signature}`);
  };

  return (
    <Modal visible={visible} animationType="slide" transparent statusBarTranslucent onRequestClose={onDismiss}>
      <View style={{ flex: 1, backgroundColor: colors.overlay, justifyContent: 'flex-end' }}>
        <GlassChrome
          style={{
            marginTop: insets.top + spacing.md,
            borderTopLeftRadius: radius.xl,
            borderTopRightRadius: radius.xl,
            paddingBottom: Math.max(insets.bottom, spacing.md),
            ...shadow.elevated,
          }}
        >
          <View style={{ paddingHorizontal: spacing.md, paddingTop: spacing.sm }}>
            <SheetHandle />
            <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 1.1, textTransform: 'uppercase' }}>
              Evidência
            </Text>
            <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>{title}</Text>
            <Text style={{ ...typography.body, marginTop: spacing.xs, color: colors.textSecondary }}>
              Peça ao cliente assinar com o dedo no espaço branco.
            </Text>
          </View>

          <View
            collapsable={false}
            style={{
              height: 280,
              marginHorizontal: spacing.md,
              marginTop: spacing.md,
              borderRadius: radius.lg,
              overflow: 'hidden',
              backgroundColor: '#ffffff',
              borderWidth: 2,
              borderColor: empty ? colors.borderSubtle : colors.ink,
            }}
          >
            {visible ? (
              <SignatureCanvas
                ref={ref}
                onOK={handleOk}
                onEmpty={() => setEmpty(true)}
                onBegin={() => setEmpty(false)}
                onEnd={() => setEmpty(false)}
                onClear={() => setEmpty(true)}
                descriptionText=""
                clearText=""
                confirmText=""
                webStyle={signaturePadWebStyle}
                autoClear={false}
                trimWhitespace
                penColor={colors.ink}
                backgroundColor="#ffffff"
                nestedScrollEnabled
                scrollable={false}
                androidLayerType="software"
                style={{ flex: 1, height: 280, backgroundColor: '#ffffff' }}
              />
            ) : null}
          </View>

          <View style={{ paddingHorizontal: spacing.md, paddingTop: spacing.md, gap: spacing.sm }}>
            <View style={{ flexDirection: 'row', gap: spacing.sm }}>
              <PressableScale
                onPress={() => {
                  ref.current?.clearSignature();
                  setEmpty(true);
                }}
                scaleTo={0.96}
                style={{
                  flex: 1,
                  minHeight: 48,
                  borderRadius: radius.md,
                  backgroundColor: colors.surfaceMuted,
                  alignItems: 'center',
                  justifyContent: 'center',
                }}
              >
                <Text style={{ ...typography.subtitle, fontSize: 15, color: colors.ink }}>Limpar</Text>
              </PressableScale>
              <View style={{ flex: 2 }}>
                <Button
                  label="Confirmar assinatura"
                  disabled={empty}
                  onPress={() => ref.current?.readSignature()}
                  fullWidth
                />
              </View>
            </View>
            <Button label="Cancelar" variant="ghost" onPress={onDismiss} fullWidth />
          </View>
        </GlassChrome>
      </View>
    </Modal>
  );
}
