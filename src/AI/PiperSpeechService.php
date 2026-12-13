<?php
declare(strict_types=1);

namespace RunDef\AI;

use RuntimeException;

final class PiperSpeechService
{
    private $python;
    private $dataDir;
    private $voice;
    private $httpUrl;

    public function __construct()
    {
        $storage = dirname(__DIR__, 2) . '/storage/piper';
        $this->python = getenv('RUNDEF_PIPER_PYTHON') ?: $storage . '/venv/bin/python3';
        $this->dataDir = rtrim(getenv('RUNDEF_PIPER_DATA_DIR') ?: $storage . '/voices', '/');
        $this->voice = getenv('RUNDEF_PIPER_VOICE') ?: 'es_AR-daniela-high';
        $this->httpUrl = getenv('RUNDEF_PIPER_HTTP_URL') ?: 'http://127.0.0.1:5055/synthesize';
    }

    public function synthesize(string $text): string
    {
        $text = trim($text);
        $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($text === '' || $length > 3000) {
            throw new RuntimeException('El texto debe tener entre 1 y 3000 caracteres.');
        }
        // eSpeak maps Spanish "rr" to a single trill phoneme for this voice,
        // which Daniela often renders too softly. A doubled trill keeps the
        // same written response while making the strong R more audible.
        $text = preg_replace('/rr/iu', 'rrrr', $text) ?? $text;
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $this->voice)) {
            throw new RuntimeException('El identificador de voz de Piper no es válido.');
        }

        $lock = @fopen(dirname(__DIR__, 2) . '/storage/piper/speech.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('El asistente está preparando otra respuesta de voz. Probá en unos segundos.');
        }

        try {
            // Slightly shorter phonemes make the first spoken response arrive
            // sooner and keep the voice conversational without a large pitch shift.
            $lengthScale = 0.9;
            $payload = json_encode(['text' => $text, 'length_scale' => $lengthScale], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAccept: audio/wav\r\n", 'content' => $payload, 'timeout' => 75, 'ignore_errors' => true]]);
            $audio = @file_get_contents($this->httpUrl, false, $context);
            if (is_string($audio) && substr($audio, 0, 4) === 'RIFF') return $audio;

            // Keep voice usable if the optional resident HTTP worker is stopped.
            if (!is_executable($this->python)) throw new RuntimeException('Piper no está instalado o RUNDEF_PIPER_PYTHON apunta a una ruta inválida.');
            $model = $this->dataDir . '/' . $this->voice . '.onnx';
            if (!is_file($model) || !is_file($model . '.json')) throw new RuntimeException('No se encontró el modelo de voz Piper configurado.');
            $output = tempnam(sys_get_temp_dir(), 'rundef-piper-');
            if ($output === false) throw new RuntimeException('No se pudo preparar el archivo temporal de audio.');
            try {
                $command = [$this->python, '-m', 'piper', '-m', $this->voice, '--data-dir', $this->dataDir, '--length-scale', (string)$lengthScale, '-f', $output, '--', $text];
                $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) throw new RuntimeException('No se pudo iniciar Piper.');
                fclose($pipes[0]);
                $diagnostic = stream_get_contents($pipes[2]);
                fclose($pipes[2]);
                $exitCode = proc_close($process);
                if ($exitCode !== 0 || !is_file($output) || filesize($output) < 44) throw new RuntimeException('Piper no pudo sintetizar el audio: ' . trim((string)$diagnostic));
                $audio = file_get_contents($output);
                if ($audio === false) throw new RuntimeException('No se pudo leer el audio generado por Piper.');
                return $audio;
            } finally { @unlink($output); }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
