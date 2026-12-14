"use client";

import { useEffect, useRef } from "react";
import { AlertCircle, CheckCircle2, X } from "lucide-react";

export default function StatusToast({ message, tone, onClose }: { message: string; tone: "success" | "error"; onClose: () => void }) {
  const closeRef = useRef(onClose);
  useEffect(() => { closeRef.current = onClose; }, [onClose]);
  useEffect(() => {
    if (!message) return;
    const timer = window.setTimeout(() => closeRef.current(), 6000);
    return () => window.clearTimeout(timer);
  }, [message]);
  if (!message) return null;

  const success = tone === "success";
  return <div role={success ? "status" : "alert"} className="fixed right-4 top-4 z-[110] flex max-w-[min(24rem,calc(100vw-2rem))] items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-2xl" style={{background: "#171717", borderColor: success ? "rgba(74,222,128,.5)" : "rgba(248,113,113,.5)", color: "#F5E6C8"}}>
    {success ? <CheckCircle2 size={18} className="shrink-0 text-green-400" /> : <AlertCircle size={18} className="shrink-0 text-red-400" />}
    <span className="flex-1">{message}</span>
    <button type="button" aria-label="Tutup notifikasi" onClick={onClose} className="shrink-0 rounded focus-visible:ring-2 focus-visible:ring-[#C8A24D]"><X size={16} /></button>
  </div>;
}
