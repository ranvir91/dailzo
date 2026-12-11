<div style="display: flex; justify-content: center;">
    <div style="width: 320px; border-radius: 24px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.15); font-family: ui-sans-serif, system-ui, sans-serif;">
        <div style="background: #001F44; color: #fff; padding: 16px 20px;">
            <div style="font-size: 13px; opacity: 0.7;">Order total</div>
            <div style="font-size: 24px; font-weight: 700;">₹486.00</div>
        </div>

        <div style="background: #fff; padding: 20px;">
            <div style="font-size: 14px; font-weight: 600; color: #001F44; margin-bottom: 12px;">
                Scan &amp; pay
            </div>

            <div style="display: flex; justify-content: center; padding: 16px; background: #F5F6F8; border-radius: 16px; margin-bottom: 16px;">
                @if ($qrPath)
                    <img
                        src="{{ \Illuminate\Support\Facades\Storage::disk('web')->url($qrPath) }}"
                        alt="Payment QR code"
                        style="width: 160px; height: 160px; object-fit: contain; border-radius: 8px;"
                    >
                @else
                    <div style="width: 160px; height: 160px; display: flex; align-items: center; justify-content: center; text-align: center; color: #94A3B8; font-size: 13px; border: 2px dashed #CBD5E1; border-radius: 8px; padding: 12px;">
                        No QR code uploaded yet
                    </div>
                @endif
            </div>

            <div style="display: flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 16px; border-radius: 12px; background: #FF790A; color: #fff; font-weight: 600; font-size: 14px;">
                I've paid
            </div>
        </div>
    </div>
</div>

<p style="margin-top: 16px; font-size: 12px; color: #6B7280; text-align: center;">
    Illustrative mockup only — the mobile app does not have a scan-to-pay screen built yet.
</p>
