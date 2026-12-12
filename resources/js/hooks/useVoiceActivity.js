import { unlockMicrophoneAudio } from '@/utils/microphoneAudio';
import { useCallback, useEffect, useRef, useState } from 'react';

const SILENCE_MS = 2200;
const MIN_SPEECH_MS = 900;
const SPEECH_THRESHOLD = 0.02;

function preferredAudioMimeType() {
    const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];

    return candidates.find((type) => MediaRecorder.isTypeSupported(type)) ?? '';
}

function captureIssueFromError(error) {
    const name = error?.name ?? '';

    if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
        return 'denied';
    }

    if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
        return 'missing';
    }

    return 'unsupported';
}

export function useVoiceActivity({ open, listening, onUtteranceComplete }) {
    const [captureIssue, setCaptureIssue] = useState(null);
    const streamRef = useRef(null);
    const recorderRef = useRef(null);
    const analyserRef = useRef(null);
    const sourceRef = useRef(null);
    const audioContextRef = useRef(null);
    const chunksRef = useRef([]);
    const rafRef = useRef(null);
    const silenceStartRef = useRef(null);
    const speechStartRef = useRef(null);
    const speakingRef = useRef(false);
    const onLevelRef = useRef(null);
    const onUtteranceCompleteRef = useRef(onUtteranceComplete);
    const listeningRef = useRef(listening);
    const startingRecorderRef = useRef(false);
    const discardUtteranceRef = useRef(false);
    const captureGenerationRef = useRef(0);

    onUtteranceCompleteRef.current = onUtteranceComplete;
    listeningRef.current = listening;

    const stopTracks = useCallback(() => {
        if (rafRef.current) {
            cancelAnimationFrame(rafRef.current);
            rafRef.current = null;
        }

        if (recorderRef.current && recorderRef.current.state !== 'inactive') {
            try {
                recorderRef.current.stop();
            } catch {
                // ignore
            }
        }

        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;

        sourceRef.current?.disconnect();
        sourceRef.current = null;
        analyserRef.current = null;
        audioContextRef.current = null;

        recorderRef.current = null;
        silenceStartRef.current = null;
        speechStartRef.current = null;
        speakingRef.current = false;
        startingRecorderRef.current = false;
    }, []);

    const beginRecorder = useCallback(() => {
        const stream = streamRef.current;
        if (!stream || !listeningRef.current || startingRecorderRef.current) {
            return;
        }

        if (recorderRef.current?.state === 'recording') {
            return;
        }

        startingRecorderRef.current = true;

        try {
            const mimeType = preferredAudioMimeType();
            const recorder = mimeType
                ? new MediaRecorder(stream, { mimeType })
                : new MediaRecorder(stream);
            chunksRef.current = [];
            recorderRef.current = recorder;

            recorder.ondataavailable = (event) => {
                if (event.data.size > 0) {
                    chunksRef.current.push(event.data);
                }
            };

            recorder.onstop = () => {
                startingRecorderRef.current = false;

                if (discardUtteranceRef.current) {
                    discardUtteranceRef.current = false;
                    chunksRef.current = [];
                    return;
                }

                const blob = new Blob(chunksRef.current, { type: recorder.mimeType || 'audio/webm' });
                chunksRef.current = [];

                const finalize = async () => {
                    let resumeCapture = false;

                    if (blob.size > 0) {
                        resumeCapture = (await onUtteranceCompleteRef.current?.(blob)) !== false;
                    } else {
                        resumeCapture = listeningRef.current;
                    }

                    if (resumeCapture && listeningRef.current && streamRef.current) {
                        beginRecorder();
                    }
                };

                finalize();
            };

            recorder.start(250);
        } catch {
            startingRecorderRef.current = false;
            setCaptureIssue('unsupported');
        }
    }, []);

    const monitorLevel = useCallback(() => {
        const analyser = analyserRef.current;
        const audioContext = audioContextRef.current;

        if (!analyser || !listeningRef.current || !streamRef.current || audioContext?.state !== 'running') {
            if (streamRef.current && listeningRef.current) {
                rafRef.current = requestAnimationFrame(monitorLevel);
            }

            return;
        }

        const data = new Uint8Array(analyser.fftSize);
        analyser.getByteTimeDomainData(data);

        let sum = 0;
        for (let index = 0; index < data.length; index += 1) {
            const value = (data[index] - 128) / 128;
            sum += value * value;
        }

        const rms = Math.sqrt(sum / data.length);
        onLevelRef.current?.(rms);

        if (rms > SPEECH_THRESHOLD) {
            if (!speakingRef.current) {
                speakingRef.current = true;
                speechStartRef.current = Date.now();
            }

            silenceStartRef.current = null;
        } else if (speakingRef.current) {
            silenceStartRef.current ??= Date.now();

            const speechDuration = Date.now() - (speechStartRef.current ?? Date.now());
            const silenceDuration = Date.now() - silenceStartRef.current;

            if (silenceDuration >= SILENCE_MS && speechDuration >= MIN_SPEECH_MS) {
                speakingRef.current = false;
                silenceStartRef.current = null;
                speechStartRef.current = null;

                if (recorderRef.current?.state === 'recording') {
                    try {
                        recorderRef.current.requestData();
                    } catch {
                        // ignore
                    }

                    recorderRef.current.stop();
                }

                rafRef.current = requestAnimationFrame(monitorLevel);
                return;
            }
        }

        rafRef.current = requestAnimationFrame(monitorLevel);
    }, []);

    const ensureStream = useCallback(async () => {
        const generation = captureGenerationRef.current;

        if (streamRef.current) {
            beginRecorder();
            setCaptureIssue(null);
            return;
        }

        const audioContext = unlockMicrophoneAudio();

        if (!audioContext) {
            if (generation === captureGenerationRef.current) {
                setCaptureIssue('unsupported');
            }

            return;
        }

        if (audioContext.state === 'suspended') {
            try {
                await audioContext.resume();
            } catch {
                // A later click on "Ativar microfone" resumes the context inside a user gesture.
            }
        }

        if (generation !== captureGenerationRef.current || !listeningRef.current) {
            return;
        }

        if (audioContext.state !== 'running') {
            setCaptureIssue('blocked');
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                },
            });

            if (generation !== captureGenerationRef.current || !listeningRef.current) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            streamRef.current = stream;
            audioContextRef.current = audioContext;

            const source = audioContext.createMediaStreamSource(stream);
            const analyser = audioContext.createAnalyser();
            analyser.fftSize = 512;
            source.connect(analyser);
            sourceRef.current = source;
            analyserRef.current = analyser;
            setCaptureIssue(null);

            if (!rafRef.current) {
                rafRef.current = requestAnimationFrame(monitorLevel);
            }

            beginRecorder();
        } catch (error) {
            if (generation === captureGenerationRef.current) {
                setCaptureIssue(captureIssueFromError(error));
            }

            stopTracks();
        }
    }, [beginRecorder, monitorLevel, stopTracks]);

    const releaseCapture = useCallback(() => {
        captureGenerationRef.current += 1;
        speakingRef.current = false;
        silenceStartRef.current = null;
        speechStartRef.current = null;

        if (recorderRef.current?.state === 'recording') {
            discardUtteranceRef.current = true;

            try {
                recorderRef.current.stop();
            } catch {
                // ignore
            }
        }

        stopTracks();
    }, [stopTracks]);

    const retryCapture = useCallback(() => {
        unlockMicrophoneAudio();
        setCaptureIssue(null);
        ensureStream();
    }, [ensureStream]);

    useEffect(() => {
        if (!open) {
            releaseCapture();
            setCaptureIssue(null);
            return undefined;
        }

        if (listening) {
            ensureStream();
        } else {
            releaseCapture();
        }

        return undefined;
    }, [open, listening, ensureStream, releaseCapture]);

    useEffect(() => () => stopTracks(), [stopTracks]);

    const setOnLevel = useCallback((handler) => {
        onLevelRef.current = handler;
    }, []);

    return { setOnLevel, stop: stopTracks, captureIssue, retryCapture };
}
