import { transcribeAudio } from '@/utils/aiApi';
import { useCallback, useRef, useState } from 'react';

export function useAudioTranscription({ onTranscribed }) {
    const [recording, setRecording] = useState(false);
    const [transcribing, setTranscribing] = useState(false);
    const mediaRecorderRef = useRef(null);
    const chunksRef = useRef([]);

    const stop = useCallback(() => {
        if (mediaRecorderRef.current && mediaRecorderRef.current.state !== 'inactive') {
            mediaRecorderRef.current.stop();
        }
    }, []);

    const start = useCallback(async () => {
        if (recording || transcribing) {
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const recorder = new MediaRecorder(stream);
            chunksRef.current = [];
            mediaRecorderRef.current = recorder;

            recorder.ondataavailable = (event) => {
                if (event.data.size > 0) {
                    chunksRef.current.push(event.data);
                }
            };

            recorder.onstop = async () => {
                stream.getTracks().forEach((track) => track.stop());
                setRecording(false);

                const blob = new Blob(chunksRef.current, { type: 'audio/webm' });

                if (blob.size === 0) {
                    return;
                }

                setTranscribing(true);

                try {
                    const result = await transcribeAudio(blob);
                    const text = result?.text?.trim();

                    if (text) {
                        onTranscribed?.(text);
                    }
                } catch {
                    // ignore — caller may show error in drawer
                } finally {
                    setTranscribing(false);
                }
            };

            recorder.start();
            setRecording(true);
        } catch {
            setRecording(false);
        }
    }, [recording, transcribing, onTranscribed]);

    const toggle = useCallback(() => {
        if (recording) {
            stop();
        } else {
            start();
        }
    }, [recording, start, stop]);

    return {
        recording,
        transcribing,
        toggle,
        stop,
    };
}
