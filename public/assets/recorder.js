// Camera, mic level meter, MediaRecorder (lightweight ~480p bitrate) & File Upload helper
window.Recorder = (function () {
    let mediaStream = null;
    let mediaRecorder = null;
    let recordedChunks = [];
    let timerInterval = null;
    let seconds = 0;
    let facingMode = 'user';
    let audioCtx = null;
    let analyser = null;
    let meterRaf = null;
    let blob = null;
    let blobUrl = null;
    let sourceType = 'camera'; // 'camera' | 'upload'
    let mimeType = 'video/webm';
    let maxSeconds = 180;
    let callbacks = {};

    function pickMimeType() {
        if (typeof MediaRecorder === 'undefined') return '';
        const candidates = [
            'video/mp4;codecs=avc1.42E01E,mp4a.40.2',
            'video/mp4',
            'video/webm;codecs=vp9,opus',
            'video/webm;codecs=vp8,opus',
            'video/webm',
        ];
        for (const c of candidates) {
            if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(c)) {
                return c;
            }
        }
        return '';
    }

    function formatTime(sec) {
        const s = Math.max(0, Math.floor(sec));
        return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    }

    function stopMeter() {
        if (meterRaf) {
            cancelAnimationFrame(meterRaf);
            meterRaf = null;
        }
        if (audioCtx) {
            audioCtx.close().catch(() => {});
            audioCtx = null;
        }
        analyser = null;
        const bar = document.getElementById('micLevelBar');
        if (bar) bar.style.width = '0%';
    }

    function startMeter(stream) {
        stopMeter();
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx || !stream.getAudioTracks().length) return;
            audioCtx = new Ctx();
            const source = audioCtx.createMediaStreamSource(stream);
            analyser = audioCtx.createAnalyser();
            analyser.fftSize = 256;
            source.connect(analyser);
            const data = new Uint8Array(analyser.frequencyBinCount);
            const tick = () => {
                if (!analyser) return;
                analyser.getByteFrequencyData(data);
                let sum = 0;
                for (let i = 0; i < data.length; i++) sum += data[i];
                const avg = sum / data.length;
                const pct = Math.min(100, Math.round((avg / 90) * 100));
                const bar = document.getElementById('micLevelBar');
                if (bar) bar.style.width = pct + '%';
                meterRaf = requestAnimationFrame(tick);
            };
            meterRaf = requestAnimationFrame(tick);
        } catch (e) {
            // AudioContext optional; skip meter silently
        }
    }

    function stopStream() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        stopMeter();
        if (mediaStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }
    }

    function setButtons(mode) {
        const show = (id, yes) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.classList.toggle('hidden', !yes);
        };
        show('btnStartCamera', mode === 'idle' || mode === 'preview');
        show('btnSwitchCamera', mode === 'ready');
        show('btnStartRecord', mode === 'ready');
        show('btnStopRecord', mode === 'recording');
        show('btnRetake', mode === 'preview');
        const meterWrap = document.getElementById('micMeterWrap');
        if (meterWrap) meterWrap.classList.toggle('hidden', mode !== 'ready' && mode !== 'recording');
        const badge = document.getElementById('recordingBadge');
        if (badge) {
            badge.classList.toggle('hidden', mode !== 'recording');
            badge.classList.toggle('flex', mode === 'recording');
        }
        const submitBtn = document.getElementById('btnSubmitVideo');
        if (submitBtn) submitBtn.disabled = mode !== 'preview' || !blob;
    }

    async function startCamera(opts) {
        if (opts && opts.maxSeconds) maxSeconds = opts.maxSeconds;
        if (opts && opts.callbacks) callbacks = opts.callbacks;
        stopStream();

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            callbacks.onError?.('Browser tidak mendukung kamera. Gunakan tombol Upload File Video.');
            return;
        }

        try {
            mediaStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode, width: { ideal: 640 }, height: { ideal: 480 }, frameRate: { ideal: 24, max: 30 } },
                audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
            });
            const cam = document.getElementById('cameraPreview');
            const rec = document.getElementById('recordedPreview');
            const ph = document.getElementById('cameraPlaceholder');
            if (cam) {
                cam.srcObject = mediaStream;
                cam.classList.remove('hidden');
            }
            if (rec) rec.classList.add('hidden');
            if (ph) ph.classList.add('hidden');

            startMeter(mediaStream);
            setButtons('ready');
            callbacks.onInfo?.('Kamera & mikrofon aktif. Siap merekam bacaan.');
        } catch (err) {
            callbacks.onError?.('Izin kamera/mikrofon ditolak atau tidak tersedia. Gunakan tombol Upload File Video.');
        }
    }

    async function switchCamera() {
        facingMode = facingMode === 'user' ? 'environment' : 'user';
        await startCamera();
    }

    function startRecording() {
        if (!mediaStream) return;
        recordedChunks = [];
        const picked = pickMimeType();
        const opts = { videoBitsPerSecond: 750000, audioBitsPerSecond: 96000 };
        if (picked) opts.mimeType = picked;

        try {
            mediaRecorder = new MediaRecorder(mediaStream, opts);
        } catch (e) {
            try {
                mediaRecorder = new MediaRecorder(mediaStream);
            } catch (e2) {
                callbacks.onError?.('MediaRecorder tidak didukung di browser ini. Gunakan Upload File Video.');
                return;
            }
        }
        mimeType = mediaRecorder.mimeType || picked || 'video/webm';
        sourceType = 'camera';

        mediaRecorder.ondataavailable = (e) => {
            if (e.data && e.data.size > 0) recordedChunks.push(e.data);
        };

        mediaRecorder.onstop = () => {
            const finalMime = (mimeType || 'video/webm').split(';')[0];
            blob = new Blob(recordedChunks, { type: finalMime });
            if (blobUrl) URL.revokeObjectURL(blobUrl);
            blobUrl = URL.createObjectURL(blob);

            const cam = document.getElementById('cameraPreview');
            const rec = document.getElementById('recordedPreview');
            if (cam) cam.classList.add('hidden');
            if (rec) {
                rec.src = blobUrl;
                rec.classList.remove('hidden');
            }
            stopStream();
            setButtons('preview');
            callbacks.onRecordingChange?.(false);
            callbacks.onPreviewReady?.(blob, seconds, sourceType);
        };

        mediaRecorder.start(500);
        seconds = 0;
        const timerEl = document.getElementById('recordTimer');
        if (timerEl) timerEl.textContent = formatTime(0);

        timerInterval = setInterval(() => {
            seconds++;
            const el = document.getElementById('recordTimer');
            if (el) el.textContent = formatTime(seconds);
            if (seconds >= maxSeconds) {
                stopRecording();
                callbacks.onInfo?.(`Batas durasi maksimal (${formatTime(maxSeconds)}) tercapai. Rekaman dihentikan otomatis.`);
            }
        }, 1000);

        setButtons('recording');
        callbacks.onRecordingChange?.(true);
    }

    function stopRecording() {
        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
    }

    function handleFileUpload(event, opts) {
        if (opts && opts.callbacks) callbacks = opts.callbacks;
        const file = event.target.files && event.target.files[0];
        if (!file) return;
        const maxMb = (opts && opts.maxMb) || 50;
        if (file.size > maxMb * 1024 * 1024) {
            callbacks.onError?.(`Ukuran file melebihi batas maksimal ${maxMb} MB.`);
            event.target.value = '';
            return;
        }

        stopStream();
        blob = file;
        sourceType = 'upload';
        mimeType = file.type || 'video/mp4';
        if (blobUrl) URL.revokeObjectURL(blobUrl);
        blobUrl = URL.createObjectURL(file);

        const cam = document.getElementById('cameraPreview');
        const rec = document.getElementById('recordedPreview');
        const ph = document.getElementById('cameraPlaceholder');
        if (cam) cam.classList.add('hidden');
        if (ph) ph.classList.add('hidden');
        if (rec) {
            rec.src = blobUrl;
            rec.classList.remove('hidden');
            rec.onloadedmetadata = () => {
                seconds = Math.round(rec.duration || 0);
                callbacks.onPreviewReady?.(blob, seconds, sourceType);
            };
        }
        setButtons('preview');
        callbacks.onRecordingChange?.(false);
        callbacks.onInfo?.(`File "${file.name}" (${(file.size / (1024 * 1024)).toFixed(2)} MB) siap dikirim.`);
    }

    function reset() {
        stopStream();
        if (blobUrl) {
            URL.revokeObjectURL(blobUrl);
            blobUrl = null;
        }
        blob = null;
        seconds = 0;
        sourceType = 'camera';
        callbacks.onRecordingChange?.(false);
    }

    function getPayload() {
        if (!blob) return null;
        const ext = (blob.type || mimeType || '').includes('mp4') ? 'mp4'
            : ((blob.type || mimeType || '').includes('quicktime') ? 'mov'
                : ((blob.type || mimeType || '').includes('ogg') ? 'ogv' : 'webm'));
        const fileName = blob.name || (`rekaman_alfatihah_${Date.now()}.${ext}`);
        return { blob, fileName, durationSeconds: seconds, sourceType };
    }

    function setCallbacks(cb, maxDur) {
        callbacks = cb || {};
        if (maxDur) maxSeconds = maxDur;
    }

    return {
        startCamera,
        switchCamera,
        startRecording,
        stopRecording,
        handleFileUpload,
        stopStream,
        reset,
        getPayload,
        setCallbacks,
        formatTime,
    };
})();
