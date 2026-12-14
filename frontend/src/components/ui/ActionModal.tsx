"use client";

import React, { useEffect, useRef } from "react";
import { AlertTriangle, X } from "lucide-react";

type ActionModalProps = {
  open: boolean;
  title: string;
  message: string;
  confirmLabel: string;
  cancelLabel?: string;
  danger?: boolean;
  inputLabel?: string;
  inputValue?: string;
  inputType?: "text" | "textarea";
  onInputChange?: (value: string) => void;
  confirmDisabled?: boolean;
  busy?: boolean;
  error?: string;
  onConfirm: () => void;
  onClose: () => void;
};

export default function ActionModal({
  open,
  title,
  message,
  confirmLabel,
  cancelLabel = "Batal",
  danger = false,
  inputLabel,
  inputValue = "",
  inputType = "textarea",
  onInputChange,
  confirmDisabled = false,
  busy = false,
  error,
  onConfirm,
  onClose,
}: ActionModalProps) {
  const panelRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLInputElement | HTMLTextAreaElement>(null);
  const returnFocusRef = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!open) return;
    returnFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const frame = requestAnimationFrame(() => (inputRef.current ?? panelRef.current?.querySelector<HTMLElement>("button"))?.focus());
    return () => { cancelAnimationFrame(frame); returnFocusRef.current?.focus(); };
  }, [open]);

  if (!open) return null;

  const handleKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
    if (event.key === "Escape" && !busy) { event.stopPropagation(); onClose(); return; }
    if (event.key !== "Tab") return;
    const controls = Array.from(panelRef.current?.querySelectorAll<HTMLElement>("button:not(:disabled), input:not(:disabled), textarea:not(:disabled)") ?? []);
    if (!controls.length) return;
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  };

  return (
    <div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 px-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="action-modal-title" onKeyDown={handleKeyDown}>
      <div ref={panelRef} className="max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl p-5 shadow-2xl" style={{ background: "#171717", border: "1px solid rgba(200,162,77,.35)" }}>
        <div className="flex items-start justify-between gap-4">
          <div className="flex items-start gap-3">
            <div className="rounded-full p-2" style={{ background: danger ? "rgba(239,68,68,.14)" : "rgba(200,162,77,.14)", color: danger ? "#f87171" : "#C8A24D" }}>
              <AlertTriangle size={18} />
            </div>
            <div>
              <h2 id="action-modal-title" className="text-base font-semibold" style={{ color: "#F5E6C8", fontFamily: "var(--font-cinzel)" }}>{title}</h2>
              <p className="mt-2 whitespace-pre-line text-sm leading-relaxed" style={{ color: "#BDBDBD", fontFamily: "var(--font-poppins)" }}>{message}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} disabled={busy} aria-label="Tutup" style={{ color: "#888" }}><X size={18} /></button>
        </div>

        {inputLabel ? (
          <label className="mt-4 block text-xs" style={{ color: "#C8A24D", fontFamily: "var(--font-poppins)" }}>
            {inputLabel}
            {inputType === "text" ? <input ref={inputRef as React.RefObject<HTMLInputElement>} type="text" autoComplete="off" value={inputValue} disabled={busy} onChange={(event) => onInputChange?.(event.target.value)} className="mt-2 w-full rounded-xl px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-[#C8A24D]" style={{ background: "#101010", border: "1px solid rgba(200,162,77,.35)", color: "#F5E6C8" }} /> : <textarea ref={inputRef as React.RefObject<HTMLTextAreaElement>} value={inputValue} disabled={busy} onChange={(event) => onInputChange?.(event.target.value)} rows={3} className="mt-2 w-full resize-none rounded-xl px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-[#C8A24D]" style={{ background: "#101010", border: "1px solid rgba(200,162,77,.35)", color: "#F5E6C8" }} />}
          </label>
        ) : null}

        {error && <p role="alert" className="mt-3 text-sm text-red-400">{error}</p>}

        <div className="mt-5 flex justify-end gap-2">
          <button type="button" onClick={onClose} disabled={busy} className="rounded-xl px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-[#C8A24D] disabled:opacity-50" style={{ color: "#BDBDBD", background: "rgba(255,255,255,.06)" }}>{cancelLabel}</button>
          <button type="button" onClick={onConfirm} disabled={confirmDisabled || busy} className="rounded-xl px-4 py-2 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-[#C8A24D] disabled:cursor-not-allowed disabled:opacity-50" style={{ color: danger ? "#fff" : "#111", background: danger ? "#b91c1c" : "linear-gradient(135deg,#F5D06F,#C8A24D)" }}>{busy ? "Memproses..." : confirmLabel}</button>
        </div>
      </div>
    </div>
  );
}
