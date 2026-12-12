import axios from 'axios';

export async function startCockpitVoiceSession() {
    const response = await axios.post(route('ai.cockpit.session.store'), {}, {
        headers: { Accept: 'application/json' },
    });

    return response.data;
}

export async function closeCockpitVoiceSession(conversationId) {
    const response = await axios.post(
        route('ai.cockpit.session.close', conversationId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function sendCockpitVoiceTurn({ conversationId, kind, message, files = [] }) {
    const response = await axios.post(
        route('ai.cockpit.turn'),
        {
            conversation_id: conversationId,
            kind,
            message,
            files,
        },
        { headers: { Accept: 'application/json', 'Content-Type': 'application/json' } },
    );

    return response.data;
}

export async function synthesizeCockpitSpeech(text) {
    try {
        const response = await axios.post(
            route('ai.cockpit.tts'),
            { text },
            { headers: { Accept: 'application/json', 'Content-Type': 'application/json' } },
        );

        return response.data;
    } catch (error) {
        if (error?.response?.status === 422) {
            return error.response.data;
        }

        throw error;
    }
}

export async function fetchCockpitVoiceSession(conversationId) {
    const response = await axios.get(route('ai.cockpit.session.show', conversationId), {
        headers: { Accept: 'application/json' },
    });

    return response.data;
}

export async function confirmCockpitVoiceAction(conversationId) {
    const response = await axios.post(
        route('ai.cockpit.session.confirm', conversationId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function rejectCockpitVoiceAction(conversationId) {
    const response = await axios.post(
        route('ai.cockpit.session.reject', conversationId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export { transcribeAudio } from '@/utils/aiApi';
