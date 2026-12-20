(() => {
    'use strict';

    const get = id => document.getElementById(id);
    const dialog = get('speaking-lab');
    if (dialog.dataset.serverReady !== '1') return;

    const form = get('speaking-form');
    const answer = get('speaking-answer');
    const send = form.querySelector('[type=submit]');
    const finish = get('speaking-finish');
    const start = get('speaking-start');
    const mic = get('speaking-mic');
    const language = get('speaking-language');
    const languageLabel = get('speaking-language-label');
    const log = get('speaking-log');
    const status = get('speaking-status');
    const review = get('speaking-review');
    const audio = get('speaking-audio');
    const modelStatus = get('speaking-model-status');
    const replay = get('speaking-replay');
    const supportedFormats = [['audio/mp4', 'mp4'], ['audio/webm;codecs=opus', 'webm'], ['audio/ogg;codecs=opus', 'ogg']];
    const format = supportedFormats.find(([type]) => window.MediaRecorder?.isTypeSupported?.(type));
    let controller;
    let stopRecording;
    let busy = false;
    let history = [];

    function updateControls() {
        send.disabled = busy || !!stopRecording;
        finish.disabled = send.disabled || !history.length;
        mic.disabled = busy;
    }

    async function request(operation, fields) {
        const current = controller;
        busy = true;
        updateControls();
        try {
            const data = new FormData();
            data.set('operation', operation);
            fields(data);
            const response = await fetch('student.php?speaking=1', {
                method: 'POST',
                headers: { 'X-Student-CSRF': dialog.dataset.csrf },
                body: data,
                signal: current.signal
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Сервис сейчас недоступен.');
            return current.signal.aborted ? null : result;
        } catch (error) {
            if (!current.signal.aborted) status.textContent = error.message || 'Проверь соединение и попробуй снова.';
            return null;
        } finally {
            if (controller === current) {
                busy = false;
                updateControls();
            }
        }
    }

    function addLine(text, assistant) {
        const row = document.createElement('li');
        row.textContent = text;
        if (assistant) row.lang = 'en-GB';
        log.append(row);
        row.scrollIntoView({ block: 'nearest' });
    }

    function stopPlayback() {
        audio.pause();
        audio.removeAttribute('src');
        audio.hidden = true;
        replay.disabled = true;
    }

    function reset() {
        controller?.abort();
        stopRecording?.();
        stopRecording = undefined;
        controller = new AbortController();
        stopPlayback();
        history = [];
        busy = false;
        form.reset();
        log.replaceChildren();
        status.textContent = '';
        review.hidden = true;
        start.hidden = false;
        form.hidden = true;
        mic.hidden = true;
        languageLabel.hidden = true;
        modelStatus.textContent = 'Для ответа Яндекс Cloud обрабатывает сообщения и голосовые реплики. Не называй личные данные. Ответ озвучивает синтезированный британский голос Alan.';
        updateControls();
    }

    get('open-speaking').addEventListener('click', () => {
        dialog.showModal();
        reset();
    });
    get('speaking-restart').addEventListener('click', reset);

    start.addEventListener('click', () => {
        start.hidden = true;
        modelStatus.textContent = '';
        form.hidden = false;
        mic.hidden = !format || !navigator.mediaDevices?.getUserMedia;
        languageLabel.hidden = mic.hidden;
        status.textContent = mic.hidden ? 'В этом браузере можно отправить вопрос текстом и прослушать ответ.' : '';
        answer.focus();
    });

    mic.addEventListener('click', async () => {
        if (stopRecording) {
            stopRecording();
            return;
        }
        const current = controller;
        const selectedLanguage = language.value;
        let stream;
        busy = true;
        updateControls();
        status.textContent = 'Запрашиваю доступ к микрофону…';
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            if (current.signal.aborted) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }
            audio.pause();
            const [type, extension] = format;
            const recorder = new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 32000 });
            const chunks = [];
            const release = () => stream.getTracks().forEach(track => track.stop());
            let failed = false;
            recorder.addEventListener('dataavailable', event => {
                if (event.data.size) chunks.push(event.data);
            });
            recorder.addEventListener('error', () => {
                failed = true;
                stopRecording?.();
            });
            recorder.addEventListener('stop', async () => {
                clearTimeout(timer);
                release();
                if (current.signal.aborted) return;
                stopRecording = undefined;
                mic.textContent = 'Ответить голосом';
                updateControls();
                if (failed || !chunks.length) {
                    status.textContent = 'Запись не получилась. Попробуй ещё раз.';
                    return;
                }
                status.textContent = 'Распознаю речь…';
                const result = await request('transcribe', data => {
                    data.set('audio', new Blob(chunks, { type }), 'speech.' + extension);
                    data.set('language', selectedLanguage);
                });
                if (!result) return;
                answer.value = result.text;
                status.textContent = 'Проверь распознанный текст и нажми «Отправить».';
                answer.focus();
            });
            recorder.start();
            stopRecording = () => {
                if (recorder.state === 'recording') recorder.stop();
                release();
            };
            const timer = setTimeout(stopRecording, 25000);
            mic.textContent = 'Закончить запись';
            status.textContent = 'Слушаю… До 25 секунд.';
        } catch {
            stream?.getTracks().forEach(track => track.stop());
            if (!current.signal.aborted) status.textContent = 'Микрофон недоступен. Можно написать сообщение.';
        } finally {
            if (current === controller && !current.signal.aborted) {
                busy = false;
                updateControls();
            }
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const text = answer.value.trim();
        if (send.disabled || !text) return;
        status.textContent = 'Готовлю ответ…';
        stopPlayback();
        const message = { role: 'user', text };
        const result = await request('reply', data => data.set('messages', JSON.stringify([...history.slice(-24), message])));
        if (!result) return;
        history.push(message, { role: 'assistant', text: result.text });
        addLine(text, false);
        addLine(result.text, true);
        answer.value = '';
        status.textContent = '';
        if (result.audio) {
            audio.src = 'data:audio/wav;base64,' + result.audio;
            audio.hidden = false;
            replay.disabled = false;
            audio.play().catch(() => { /* Safari may require a separate tap. */ });
        } else {
            status.textContent = 'Озвучка сейчас недоступна. Ответ показан текстом.';
        }
        updateControls();
    });

    replay.addEventListener('click', () => {
        audio.currentTime = 0;
        audio.play().catch(() => { status.textContent = 'Нажми кнопку воспроизведения под ответом.'; });
    });

    finish.addEventListener('click', async () => {
        const messages = history.filter(message => message.role === 'user').slice(-25);
        if (finish.disabled) return;
        audio.pause();
        status.textContent = 'Готовлю разбор…';
        const result = await request('review', data => data.set('messages', JSON.stringify(messages)));
        if (!result) return;
        status.textContent = '';
        form.hidden = true;
        mic.hidden = true;
        languageLabel.hidden = true;
        review.hidden = false;
        get('speaking-ai').textContent = result.text;
        get('speaking-review-title').focus();
    });

    dialog.addEventListener('close', () => {
        controller?.abort();
        stopRecording?.();
        stopPlayback();
    });
})();
