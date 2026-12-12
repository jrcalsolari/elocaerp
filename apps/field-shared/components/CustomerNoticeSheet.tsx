import { FontAwesome6 } from '@expo/vector-icons';
import { useEffect } from 'react';
import { Modal, Pressable, Text, View } from 'react-native';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { CustomerNoticeReceipt } from '../fieldShare';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { buttonIcons } from '../icons';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { Button } from './Button';
import { GlassChrome } from './GlassSurface';
import { SheetHandle } from './SheetHandle';

type Props = {
  visible: boolean;
  onSite: boolean;
  customerName?: string | null;
  customerEmail?: string | null;
  serviceOrderNumber?: string | null;
  sending?: boolean;
  receipt?: CustomerNoticeReceipt | null;
  onDismiss: () => void;
  onSend: () => void;
};

export function CustomerNoticeSheet({
  visible,
  onSite,
  customerName,
  customerEmail,
  serviceOrderNumber,
  sending = false,
  receipt = null,
  onDismiss,
  onSend,
}: Props) {
  const insets = useSafeAreaInsets();
  const haptics = useFieldHaptics();
  const email = (receipt?.email || customerEmail || '').trim();
  const name = (customerName || '').trim();
  const order = serviceOrderNumber?.trim() ? `O.S. ${serviceOrderNumber.trim()}` : 'esta visita';
  const sent = Boolean(receipt && !receipt.error && email);
  const failed = Boolean(receipt?.error);
  const missingEmail = !email && !sending && !sent;
  const accent = sent ? colors.success : failed || missingEmail ? colors.warning : colors.primary;

  useEffect(() => {
    if (sent) {
      void haptics.success();
    }
  }, [sent, haptics.success]);

  const preview = onSite
    ? `O técnico já está no local do atendimento da ${order}.`
    : `O técnico está a caminho da ${order}. O mapa mostra o deslocamento em tempo real.`;

  const close = () => {
    if (sending) {
      return;
    }
    onDismiss();
  };

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={close}>
      <Pressable
        style={{ flex: 1, backgroundColor: colors.overlay, justifyContent: 'flex-end' }}
        onPress={close}
      >
        <Pressable onPress={(event) => event.stopPropagation()} style={{ borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, overflow: 'hidden' }}>
          <GlassChrome
            style={{
              paddingHorizontal: spacing.md,
              paddingTop: spacing.sm,
              paddingBottom: Math.max(insets.bottom, spacing.xl),
              ...shadow.elevated,
            }}
          >
            <SheetHandle />
            <Animated.View entering={FadeInDown.springify().damping(18)}>
              <View style={{ height: 3, width: 48, borderRadius: 2, backgroundColor: accent, marginBottom: spacing.sm }} />
              <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 1.1, textTransform: 'uppercase' }}>
                Aviso ao cliente
              </Text>

              {sent ? (
                <SentBody name={name} email={email} onSite={onSite} onDismiss={close} />
              ) : failed ? (
                <FailedBody
                  message={receipt?.error ?? 'Não foi possível enviar o e-mail.'}
                  sending={sending}
                  onRetry={onSend}
                  onDismiss={close}
                />
              ) : missingEmail ? (
                <MissingEmailBody name={name} onDismiss={close} />
              ) : (
                <PreviewBody
                  title={onSite ? 'Avisar que cheguei' : 'Avisar que estou a caminho'}
                  name={name}
                  email={email}
                  preview={preview}
                  sending={sending}
                  onSend={() => {
                    void haptics.lightImpact();
                    onSend();
                  }}
                  onDismiss={close}
                />
              )}
            </Animated.View>
          </GlassChrome>
        </Pressable>
      </Pressable>
    </Modal>
  );
}

function PreviewBody({
  title,
  name,
  email,
  preview,
  sending,
  onSend,
  onDismiss,
}: {
  title: string;
  name: string;
  email: string;
  preview: string;
  sending: boolean;
  onSend: () => void;
  onDismiss: () => void;
}) {
  return (
    <>
      <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>{title}</Text>
      <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary }}>
        Confira a mensagem antes de enviar. O cliente recebe este e-mail agora.
      </Text>
      <MessageCard name={name} email={email} preview={preview} />
      <Button
        label={sending ? 'Enviando e-mail…' : 'Enviar e-mail'}
        icon={buttonIcons.send}
        loading={sending}
        disabled={sending}
        fullWidth
        onPress={onSend}
      />
      <View style={{ marginTop: spacing.sm }}>
        <Button label="Agora não" variant="ghost" disabled={sending} fullWidth onPress={onDismiss} />
      </View>
    </>
  );
}

function MessageCard({ name, email, preview }: { name: string; email: string; preview: string }) {
  return (
    <View
      style={{
        marginTop: spacing.md,
        marginBottom: spacing.lg,
        borderRadius: radius.lg,
        backgroundColor: colors.surfaceMuted,
        padding: spacing.md,
        gap: spacing.sm,
      }}
    >
      <Text style={{ ...typography.caption, color: colors.textMuted, letterSpacing: 1.1, textTransform: 'uppercase' }}>
        Para
      </Text>
      <Text style={typography.title}>{name || 'Cliente'}</Text>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
        <FontAwesome6 name="envelope" size={14} color={colors.primary} />
        <Text style={{ ...typography.body, color: colors.ink, flex: 1 }}>{email}</Text>
      </View>
      <View style={{ height: 1, backgroundColor: colors.border, marginVertical: spacing.xs }} />
      <Text style={{ ...typography.body, color: colors.textSecondary, lineHeight: 22 }}>{preview}</Text>
    </View>
  );
}

function SentBody({
  name,
  email,
  onSite,
  onDismiss,
}: {
  name: string;
  email: string;
  onSite: boolean;
  onDismiss: () => void;
}) {
  return (
    <>
      <View
        style={{
          width: 64,
          height: 64,
          borderRadius: 32,
          backgroundColor: colors.success,
          alignItems: 'center',
          justifyContent: 'center',
          marginTop: spacing.md,
        }}
      >
        <FontAwesome6 name="check" size={26} color="#fff" />
      </View>
      <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.md }}>E-mail enviado</Text>
      <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary, lineHeight: 22 }}>
        {name ? `${name} recebeu o aviso em ` : 'Enviado para '}
        <Text style={{ ...typography.body, color: colors.ink, fontFamily: typography.title.fontFamily }}>{email}</Text>
        .
      </Text>
      <Text style={{ ...typography.body, marginTop: spacing.sm, marginBottom: spacing.lg, color: colors.textSecondary, lineHeight: 22 }}>
        {onSite
          ? 'A mensagem avisa que o técnico já está no local.'
          : 'O link abre o mapa e a posição atualiza sozinha enquanto o deslocamento continua.'}
      </Text>
      <Button label="Fechar" icon={buttonIcons.check} fullWidth onPress={onDismiss} />
    </>
  );
}

function MissingEmailBody({ name, onDismiss }: { name: string; onDismiss: () => void }) {
  return (
    <>
      <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>Cliente sem e-mail</Text>
      <Text style={{ ...typography.body, marginTop: spacing.sm, marginBottom: spacing.lg, color: colors.textSecondary, lineHeight: 22 }}>
        {name ? `${name} não tem e-mail no cadastro.` : 'Este cliente não tem e-mail no cadastro.'} Inclua o e-mail
        do parceiro para enviar o aviso e o mapa.
      </Text>
      <Button label="Entendi" fullWidth onPress={onDismiss} />
    </>
  );
}

function FailedBody({
  message,
  sending,
  onRetry,
  onDismiss,
}: {
  message: string;
  sending: boolean;
  onRetry: () => void;
  onDismiss: () => void;
}) {
  return (
    <>
      <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>Não foi possível enviar</Text>
      <Text style={{ ...typography.body, marginTop: spacing.sm, marginBottom: spacing.lg, color: colors.textSecondary, lineHeight: 22 }}>
        {message}
      </Text>
      <Button
        label={sending ? 'Enviando e-mail…' : 'Tentar de novo'}
        icon={buttonIcons.send}
        loading={sending}
        disabled={sending}
        fullWidth
        onPress={onRetry}
      />
      <View style={{ marginTop: spacing.sm }}>
        <Button label="Fechar" variant="ghost" disabled={sending} fullWidth onPress={onDismiss} />
      </View>
    </>
  );
}
