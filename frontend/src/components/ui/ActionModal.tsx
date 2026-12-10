"use client";

import React from "react";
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
  onInputChange?: (value: string) => void;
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
  onInputChange,
  onConfirm,
  onClose,
}: ActionModalProps) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 px-4 backdrop-blur-sm" role="dialog" aria-modal="true">
      <div className="w-full max-w-md rounded-2xl p-5 shadow-2xl" style={{ background: "#171717", border: "1px solid rgba(200,162,77,.35)" }}>
        <div className="flex items-start justify-between gap-4">
          <div className="flex items-start gap-3">
            <div className="rounded-full p-2" style={{ background: danger ? "rgba(239,68,68,.14)" : "rgba(200,162,77,.14)", color: danger ? "#f87171" : "#C8A24D" }}>
              <AlertTriangle size={18} />
            </div>
            <div>
              <h2 className="text-base font-semibold" style={{ color: "#F5E6C8", fontFamily: "var(--font-cinzel)" }}>{title}</h2>
              <p className="mt-2 text-sm leading-relaxed" style={{ color: "#BDBDBD", fontFamily: "var(--font-poppins)" }}>{message}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} aria-label="Tutup" style={{ color: "#888" }}><X size={18} /></button>
        </div>

        {inputLabel ? (
          <label className="mt-4 block text-xs" style={{ color: "#C8A24D", fontFamily: "var(--font-poppins)" }}>
            {inputLabel}
            <textarea
              autoFocus
              value={inputValue}
              onChange={(event) => onInputChange?.(event.target.value)}
              rows={3}
              className="mt-2 w-full resize-none rounded-xl px-3 py-2 text-sm outline-none"
              style={{ background: "#101010", border: "1px solid rgba(200,162,77,.35)", color: "#F5E6C8" }}
            />
          </label>
        ) : null}

        <div className="mt-5 flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded-xl px-4 py-2 text-sm" style={{ color: "#BDBDBD", background: "rgba(255,255,255,.06)" }}>{cancelLabel}</button>
          <button type="button" onClick={onConfirm} className="rounded-xl px-4 py-2 text-sm font-semibold" style={{ color: danger ? "#fff" : "#111", background: danger ? "#b91c1c" : "linear-gradient(135deg,#F5D06F,#C8A24D)" }}>{confirmLabel}</button>
        </div>
      </div>
    </div>
  );
}
