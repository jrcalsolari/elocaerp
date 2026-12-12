import { Alert } from 'react-native';
import * as ImagePicker from 'expo-image-picker';

function toDataUrl(asset: ImagePicker.ImagePickerAsset): string | null {
  if (asset.base64) {
    const mime = asset.mimeType ?? 'image/jpeg';
    return `data:${mime};base64,${asset.base64}`;
  }
  return null;
}

async function pickFromCamera(): Promise<string | null> {
  const permission = await ImagePicker.requestCameraPermissionsAsync();
  if (!permission.granted) {
    Alert.alert('Câmera', 'Permita o acesso à câmera para anexar fotos.');
    return null;
  }
  const result = await ImagePicker.launchCameraAsync({
    mediaTypes: ['images'],
    quality: 0.65,
    base64: true,
  });
  if (result.canceled || !result.assets[0]) {
    return null;
  }
  return toDataUrl(result.assets[0]);
}

async function pickFromLibrary(): Promise<string | null> {
  const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!permission.granted) {
    Alert.alert('Galeria', 'Permita o acesso à galeria para anexar fotos.');
    return null;
  }
  const result = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: ['images'],
    quality: 0.65,
    base64: true,
  });
  if (result.canceled || !result.assets[0]) {
    return null;
  }
  return toDataUrl(result.assets[0]);
}

export type CaptureVisitPhotoOptions = {
  allowGallery?: boolean;
};

export function captureVisitPhoto(options: CaptureVisitPhotoOptions = {}): Promise<string | null> {
  const allowGallery = options.allowGallery !== false;

  if (!allowGallery) {
    return pickFromCamera();
  }

  return new Promise((resolve) => {
    Alert.alert('Foto da visita', 'Como deseja anexar?', [
      { text: 'Cancelar', style: 'cancel', onPress: () => resolve(null) },
      { text: 'Câmera', onPress: () => void pickFromCamera().then(resolve) },
      { text: 'Galeria', onPress: () => void pickFromLibrary().then(resolve) },
    ]);
  });
}
