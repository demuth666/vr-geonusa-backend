@php
    $pickerKey = md5(($panoramaUrl ?? '') . '|' . ($targetName ?? '') . '|' . count($existingLinks));
@endphp

<div
    wire:key="panorama-picker-{{ $pickerKey }}"
    x-data="{
        yaw: $wire.entangle(@js($yawStatePath)),
        pitch: $wire.entangle(@js($pitchStatePath)),
        labelText: $wire.entangle(@js($labelStatePath)),
        dragging: false,
        existingLinks: @js($existingLinks),
        wrapYaw(val) {
            const num = Number(val);
            if (Number.isNaN(num)) return 0;
            return ((((num + 180) % 360) + 360) % 360) - 180;
        },
        clampPitch(val) {
            const num = Number(val);
            if (Number.isNaN(num)) return 0;
            return Math.max(-90, Math.min(90, num));
        },
        leftPct(yawDeg) {
            return ((this.wrapYaw(yawDeg) + 180) / 360) * 100;
        },
        topPct(pitchDeg) {
            return ((90 - this.clampPitch(pitchDeg)) / 180) * 100;
        },
        pickFromEvent(event) {
            const rect = this.$refs.stage.getBoundingClientRect();
            if (!rect.width || !rect.height) return;
            const xFrac = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
            const yFrac = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
            this.yaw = Math.round(((xFrac * 360) - 180) * 10) / 10;
            this.pitch = Math.round((90 - yFrac * 180) * 10) / 10;
        },
        applyPreset(yawDeg, pitchDeg, suggestedLabel) {
            this.yaw = yawDeg;
            this.pitch = pitchDeg;
            if (!this.labelText || ['Maju', 'Mundur', 'Kiri', 'Kanan'].includes(String(this.labelText).trim())) {
                this.labelText = suggestedLabel;
            }
        },
        applyLabel(text) {
            this.labelText = text;
        },
        formattedYaw() {
            const num = Number(this.yaw ?? 0);
            return Number.isNaN(num) ? '0' : num.toFixed(1);
        },
        formattedPitch() {
            const num = Number(this.pitch ?? 0);
            return Number.isNaN(num) ? '0' : num.toFixed(1);
        }
    }"
    style="border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 12px; padding: 12px; background: rgba(15, 23, 42, 0.04);"
>
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px;">
        <div>
            <div style="font-size: 13px; font-weight: 700;">
                Pilih Posisi Tautan pada Panorama 360° ({{ $sourceName }})
            </div>
            <div style="font-size: 12px; opacity: 0.78;">
                Klik langsung pada lorong/tangga di gambar untuk mengatur sudut yaw &amp; pitch.
            </div>
        </div>
        <div style="font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px; background: rgba(6, 182, 212, 0.14); color: #0e7490;">
            Yaw: <span x-text="formattedYaw()"></span>° · Pitch: <span x-text="formattedPitch()"></span>°
        </div>
    </div>

    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px;">
        <span style="font-size: 11px; font-weight: 700; opacity: 0.7; margin-right: 2px;">Arah cepat:</span>
        <button type="button" x-on:click="applyPreset(0, 0, 'Maju')" style="font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid rgba(6, 182, 212, 0.45); background: rgba(6, 182, 212, 0.1); cursor: pointer;">
            Maju (0°)
        </button>
        <button type="button" x-on:click="applyPreset(90, 0, 'Kanan')" style="font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid rgba(6, 182, 212, 0.45); background: rgba(6, 182, 212, 0.1); cursor: pointer;">
            Kanan (90°)
        </button>
        <button type="button" x-on:click="applyPreset(180, 0, 'Mundur')" style="font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid rgba(6, 182, 212, 0.45); background: rgba(6, 182, 212, 0.1); cursor: pointer;">
            Mundur (180°)
        </button>
        <button type="button" x-on:click="applyPreset(-90, 0, 'Kiri')" style="font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid rgba(6, 182, 212, 0.45); background: rgba(6, 182, 212, 0.1); cursor: pointer;">
            Kiri (-90°)
        </button>

        @if ($targetName)
            <span style="font-size: 11px; font-weight: 700; opacity: 0.7; margin-left: 8px;">Label:</span>
            <button type="button" x-on:click="applyLabel(@js('Menuju ' . $targetName))" style="font-size: 11px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid rgba(16, 185, 129, 0.45); background: rgba(16, 185, 129, 0.12); cursor: pointer;">
                Menuju {{ $targetName }}
            </button>
        @endif
    </div>

    <div
        x-ref="stage"
        x-on:pointerdown="dragging = true; pickFromEvent($event)"
        x-on:pointermove="if (dragging) pickFromEvent($event)"
        x-on:pointerup.window="dragging = false"
        style="position: relative; width: 100%; aspect-ratio: 2 / 1; overflow: hidden; border-radius: 10px; border: 1px solid rgba(15, 23, 42, 0.25); background: #0f172a; cursor: crosshair; user-select: none; touch-action: none;"
    >
        @if ($panoramaUrl)
            {{-- Geser -25% lebar kontainer (-12.5% dari strip 200%) agar yaw 0° berada tepat di tengah (u = 0.75). --}}
            <div style="position: absolute; inset: 0; width: 200%; height: 100%; display: flex; transform: translateX(-12.5%); pointer-events: none;">
                <img src="{{ $panoramaUrl }}" alt="Panorama {{ $sourceName }}" draggable="false" style="width: 50%; height: 100%; object-fit: fill; display: block;" />
                <img src="{{ $panoramaUrl }}" alt="" aria-hidden="true" draggable="false" style="width: 50%; height: 100%; object-fit: fill; display: block;" />
            </div>
        @endif

        {{-- Garis bantu kompas dan horizon --}}
        <div style="position: absolute; inset: 0; pointer-events: none;">
            <div style="position: absolute; left: 0; right: 0; top: 50%; border-top: 1px dashed rgba(255, 255, 255, 0.35);"></div>
            <div style="position: absolute; top: 0; bottom: 0; left: 25%; border-left: 1px dashed rgba(255, 255, 255, 0.3);"></div>
            <div style="position: absolute; top: 0; bottom: 0; left: 50%; border-left: 1px dashed rgba(255, 255, 255, 0.45);"></div>
            <div style="position: absolute; top: 0; bottom: 0; left: 75%; border-left: 1px dashed rgba(255, 255, 255, 0.3);"></div>

            <span style="position: absolute; top: 6px; left: 8px; font-size: 10px; font-weight: 700; color: #fff; background: rgba(15, 23, 42, 0.65); padding: 2px 6px; border-radius: 4px;">Belakang -180°</span>
            <span style="position: absolute; top: 6px; left: 25%; transform: translateX(-50%); font-size: 10px; font-weight: 700; color: #fff; background: rgba(15, 23, 42, 0.65); padding: 2px 6px; border-radius: 4px;">Kiri -90°</span>
            <span style="position: absolute; top: 6px; left: 50%; transform: translateX(-50%); font-size: 10px; font-weight: 700; color: #fff; background: rgba(15, 23, 42, 0.75); padding: 2px 6px; border-radius: 4px;">Depan 0°</span>
            <span style="position: absolute; top: 6px; left: 75%; transform: translateX(-50%); font-size: 10px; font-weight: 700; color: #fff; background: rgba(15, 23, 42, 0.65); padding: 2px 6px; border-radius: 4px;">Kanan +90°</span>
            <span style="position: absolute; top: 6px; right: 8px; font-size: 10px; font-weight: 700; color: #fff; background: rgba(15, 23, 42, 0.65); padding: 2px 6px; border-radius: 4px;">Belakang +180°</span>
        </div>

        {{-- Tautan lain yang sudah ada di node ini --}}
        <template x-for="link in existingLinks" :key="link.id">
            <div
                x-bind:style="`position: absolute; left: ${leftPct(link.yaw)}%; top: ${topPct(link.pitch)}%; transform: translate(-50%, -50%); pointer-events: none; text-align: center;`"
            >
                <div style="width: 24px; height: 24px; margin: 0 auto; border-radius: 999px; border: 3px solid rgba(0, 229, 255, 0.72); background: rgba(15, 23, 42, 0.35);"></div>
                <div
                    x-text="link.label"
                    style="margin-top: 3px; font-size: 10px; font-weight: 600; color: #e2e8f0; background: rgba(15, 23, 42, 0.72); padding: 1px 6px; border-radius: 4px; white-space: nowrap;"
                ></div>
            </div>
        </template>

        {{-- Ring posisi tautan yang sedang dipilih/diedit --}}
        <div
            x-bind:style="`position: absolute; left: ${leftPct(yaw ?? 0)}%; top: ${topPct(pitch ?? 0)}%; transform: translate(-50%, -50%); pointer-events: none; text-align: center; z-index: 5;`"
        >
            <div style="width: 32px; height: 32px; margin: 0 auto; border-radius: 999px; border: 4px solid #00e5ff; box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.8), 0 0 14px rgba(0, 229, 255, 0.85); display: flex; align-items: center; justify-content: center;">
                <div style="width: 6px; height: 6px; border-radius: 999px; background: #10b981;"></div>
            </div>
            <div
                x-text="(labelText && String(labelText).trim()) ? labelText : 'Posisi Tautan'"
                style="margin-top: 4px; font-size: 11px; font-weight: 700; color: #ffffff; background: rgba(15, 23, 42, 0.88); border: 1px solid rgba(0, 229, 255, 0.65); padding: 2px 8px; border-radius: 5px; white-space: nowrap;"
            ></div>
        </div>
    </div>
</div>
