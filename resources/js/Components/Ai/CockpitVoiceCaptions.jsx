import { Fragment } from 'react';

export default function CockpitVoiceCaptions({ text, words = [], activeWordIndex = -1 }) {
    if (!text) {
        return null;
    }

    if (!words.length) {
        return (
            <p className="mx-auto max-w-2xl text-center text-lg font-medium text-white/90 md:text-xl">
                {text}
            </p>
        );
    }

    return (
        <p className="mx-auto max-w-3xl text-center text-lg font-medium leading-relaxed md:text-xl">
            {words.map((word, index) => {
                const isPast = index < activeWordIndex;
                const isActive = index === activeWordIndex;

                return (
                    <Fragment key={`${word.text}-${index}`}>
                        {index > 0 && ' '}
                        <span
                            className={
                                isActive
                                    ? 'text-white drop-shadow-[0_0_12px_rgba(255,255,255,0.85)]'
                                    : isPast
                                        ? 'text-white/95'
                                        : 'text-white/35'
                            }
                        >
                            {word.text}
                        </span>
                    </Fragment>
                );
            })}
        </p>
    );
}
