import Icon from '@/Components/Icon';
import { useState } from 'react';

const LANGUAGES = [
    { id: 'curl', label: 'cURL' },
    { id: 'node', label: 'Node.js' },
    { id: 'php', label: 'PHP' },
    { id: 'python', label: 'Python' },
];

/**
 * Exemplos prontos de como o sistema de origem deve assinar o corpo (HMAC) e enviar o evento.
 */
export default function SignatureSnippets({ url, header, algorithm, encoding, prefix, timestampHeader }) {
    const [language, setLanguage] = useState('curl');
    const [copied, setCopied] = useState(false);
    const code = buildSnippet(language, { url, header, algorithm, encoding, prefix: prefix ?? '', timestampHeader });

    const copy = async () => {
        await navigator.clipboard.writeText(code);
        setCopied(true);
        setTimeout(() => setCopied(false), 1600);
    };

    return (
        <div className="overflow-hidden rounded-2xl border border-gray-800 bg-gray-950 shadow-inner">
            <div className="flex items-center gap-1 border-b border-gray-800 px-2 py-1.5">
                {LANGUAGES.map((item) => (
                    <button
                        key={item.id}
                        type="button"
                        onClick={() => setLanguage(item.id)}
                        className={`rounded-md px-2.5 py-1 text-xs font-medium transition ${language === item.id ? 'bg-gray-800 text-white' : 'text-gray-400 hover:text-gray-200'}`}
                    >
                        {item.label}
                    </button>
                ))}
                <button type="button" onClick={copy} className="ml-auto inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs text-gray-400 hover:text-white">
                    <Icon name={copied ? 'check' : 'copy'} />
                    {copied ? 'Copiado' : 'Copiar'}
                </button>
            </div>
            <pre className="max-h-80 overflow-auto p-4 text-[12px] leading-relaxed text-gray-100"><code>{code}</code></pre>
        </div>
    );
}

function buildSnippet(language, { url, header, algorithm, encoding, prefix, timestampHeader }) {
    const withTimestamp = Boolean(timestampHeader);
    const nodeDigest = encoding === 'base64' ? 'base64' : 'hex';

    if (language === 'curl') {
        const opensslEncoding = encoding === 'base64' ? ' -binary | base64' : " | sed 's/^.* //'";
        const message = withTimestamp ? '"$TS.$BODY"' : '"$BODY"';

        return [
            "SECRET='whsec_...'",
            `BODY='{"event_id":"evt_123","id":"42","name":"Ana Souza"}'`,
            withTimestamp ? 'TS=$(date +%s)' : null,
            `SIG=$(printf '%s' ${message} | openssl dgst -${algorithm} -hmac "$SECRET"${opensslEncoding})`,
            '',
            `curl -X POST '${url}' \\`,
            "  -H 'Content-Type: application/json' \\",
            withTimestamp ? `  -H "${timestampHeader}: $TS" \\` : null,
            `  -H "${header}: ${prefix}$SIG" \\`,
            '  -d "$BODY"',
        ].filter((line) => line !== null).join('\n');
    }

    if (language === 'node') {
        return [
            "import crypto from 'node:crypto';",
            '',
            "const secret = process.env.GESTAOHUB_WEBHOOK_SECRET; // whsec_...",
            "const body = JSON.stringify({ event_id: 'evt_123', id: '42', name: 'Ana Souza' });",
            withTimestamp ? 'const timestamp = Math.floor(Date.now() / 1000).toString();' : null,
            `const signature = crypto.createHmac('${algorithm}', secret).update(${withTimestamp ? '`${timestamp}.${body}`' : 'body'}).digest('${nodeDigest}');`,
            '',
            `await fetch('${url}', {`,
            "  method: 'POST',",
            '  headers: {',
            "    'Content-Type': 'application/json',",
            withTimestamp ? `    '${timestampHeader}': timestamp,` : null,
            `    '${header}': \`${prefix}\${signature}\`,`,
            '  },',
            '  body,',
            '});',
        ].filter((line) => line !== null).join('\n');
    }

    if (language === 'php') {
        return [
            '<?php',
            '',
            "$secret = getenv('GESTAOHUB_WEBHOOK_SECRET'); // whsec_...",
            "$body = json_encode(['event_id' => 'evt_123', 'id' => '42', 'name' => 'Ana Souza']);",
            withTimestamp ? '$timestamp = (string) time();' : null,
            `$raw = hash_hmac('${algorithm}', ${withTimestamp ? '$timestamp.\'.\'.$body' : '$body'}, $secret, true);`,
            `$signature = ${encoding === 'base64' ? 'base64_encode($raw)' : 'bin2hex($raw)'};`,
            '',
            `$ch = curl_init('${url}');`,
            'curl_setopt_array($ch, [',
            '    CURLOPT_POST => true,',
            '    CURLOPT_POSTFIELDS => $body,',
            '    CURLOPT_RETURNTRANSFER => true,',
            '    CURLOPT_HTTPHEADER => [',
            "        'Content-Type: application/json',",
            withTimestamp ? `        '${timestampHeader}: '.$timestamp,` : null,
            `        '${header}: ${prefix}'.$signature,`,
            '    ],',
            ']);',
            'curl_exec($ch);',
        ].filter((line) => line !== null).join('\n');
    }

    return [
        'import base64, hashlib, hmac, json, os, time, requests',
        '',
        "secret = os.environ['GESTAOHUB_WEBHOOK_SECRET'].encode()  # whsec_...",
        "body = json.dumps({'event_id': 'evt_123', 'id': '42', 'name': 'Ana Souza'}, separators=(',', ':'))",
        withTimestamp ? 'timestamp = str(int(time.time()))' : null,
        `message = ${withTimestamp ? "f'{timestamp}.{body}'" : 'body'}.encode()`,
        `digest = hmac.new(secret, message, hashlib.${algorithm})`,
        `signature = ${encoding === 'base64' ? 'base64.b64encode(digest.digest()).decode()' : 'digest.hexdigest()'}`,
        '',
        `requests.post('${url}', data=body, headers={`,
        "    'Content-Type': 'application/json',",
        withTimestamp ? `    '${timestampHeader}': timestamp,` : null,
        `    '${header}': '${prefix}' + signature,`,
        '})',
    ].filter((line) => line !== null).join('\n');
}
