"use client";

import React, { useEffect, useState } from "react";
import { API_BASE_URL, resolveApiAssetUrl } from "../lib/api";
import { getParticipantAuthSession } from "../lib/auth-storage";

function privateUrl(value: string): string | null {
  const base = new URL(API_BASE_URL);
  const url = new URL(resolveApiAssetUrl(value) || value, base);
  const prefix = `${base.pathname.replace(/\/$/, "")}/participant-documents/`;
  return url.origin === base.origin && url.pathname.startsWith(prefix) ? url.href : null;
}

async function fetchDocument(value: string, signal?: AbortSignal): Promise<Blob> {
  const url = privateUrl(value);
  const token = getParticipantAuthSession()?.token;
  if (!url || !token) throw new Error("Silakan login untuk membuka dokumen.");
  const response = await fetch(url, {
    headers: { Authorization: `Bearer ${token}` }, cache: "no-store", signal,
  });
  if (!response.ok) throw new Error(response.status === 403
    ? "Anda tidak berhak mengakses dokumen ini." : "Dokumen tidak dapat dibuka. Silakan periksa sesi login.");
  return response.blob();
}

function useDocumentUrl(src: string): { url?: string; error?: string } {
  const [loaded, setLoaded] = useState<{ source: string; url?: string; error?: string }>();
  const token = getParticipantAuthSession()?.token;
  const protectedUrl = privateUrl(src);
  useEffect(() => {
    if (!protectedUrl) return;
    const controller = new AbortController();
    let blobUrl: string | undefined;
    void fetchDocument(protectedUrl, controller.signal).then((blob) => {
      if (controller.signal.aborted) return;
      blobUrl = URL.createObjectURL(blob);
      setLoaded({ source: protectedUrl, url: blobUrl });
    }).catch((error: Error) => {
      if (!controller.signal.aborted) setLoaded({ source: protectedUrl, error: error.message });
    });
    return () => { controller.abort(); if (blobUrl) URL.revokeObjectURL(blobUrl); };
  }, [protectedUrl, token]);
  return protectedUrl ? (loaded?.source === protectedUrl ? loaded : {}) : { url: src };
}

export function ProtectedDocumentImage({ src, alt, ...props }: React.ImgHTMLAttributes<HTMLImageElement> & { src: string }) {
  const result = useDocumentUrl(src);
  if (!result.url) return <span role={result.error ? "alert" : "status"}>{result.error || "Memuat dokumen…"}</span>;
  // eslint-disable-next-line @next/next/no-img-element
  return <img {...props} src={result.url} alt={alt || "Dokumen"} />;
}

export function ProtectedDocumentFrame({ src, title, ...props }: React.IframeHTMLAttributes<HTMLIFrameElement> & { src: string }) {
  const result = useDocumentUrl(src);
  if (!result.url) return <span role={result.error ? "alert" : "status"}>{result.error || "Memuat dokumen…"}</span>;
  return <iframe {...props} src={result.url} title={title || "Dokumen"} />;
}

export function ProtectedDocumentLink({ href, children, download, ...props }: React.AnchorHTMLAttributes<HTMLAnchorElement> & { href: string }) {
  const [error, setError] = useState("");
  return <>
    <a {...props} href={href} download={download} onClick={async (event) => {
      if (!href) { event.preventDefault(); return; }
      if (!privateUrl(href)) return;
      event.preventDefault(); setError("");
      const tab = download ? null : window.open("about:blank", "_blank");
      if (tab) tab.opener = null;
      try {
        const blob = await fetchDocument(href);
        const url = URL.createObjectURL(blob);
        if (download) {
          const link = document.createElement("a"); link.href = url;
          link.download = typeof download === "string" ? download : "dokumen";
          link.click();
        } else if (tab) { tab.location.replace(url); }
        else { throw new Error("Izinkan tab baru untuk melihat dokumen."); }
        window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      } catch (reason) {
        tab?.close(); setError(reason instanceof Error ? reason.message : "Gagal membuka dokumen.");
      }
    }}>{children}</a>
    {error ? <span role="alert" className="block text-xs text-red-400">{error}</span> : null}
  </>;
}
