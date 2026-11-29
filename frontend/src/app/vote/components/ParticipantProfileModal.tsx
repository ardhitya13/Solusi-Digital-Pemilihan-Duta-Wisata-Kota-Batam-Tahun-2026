"use client";

import { useEffect, useId, useRef } from "react";
import Image from "next/image";
import { Award, GraduationCap, Heart, Instagram, Languages, Sparkles, X } from "lucide-react";
import type { VotePublicCandidate } from "../../../context/AppContext";

function instagramUrl(value: string): string | null {
  try {
    const url = new URL(value);
    return url.protocol === "https:" && ["instagram.com", "www.instagram.com"].includes(url.hostname)
      ? url.href
      : null;
  } catch {
    return null;
  }
}

export default function ParticipantProfileModal({ candidate, photo, onClose }: {
  candidate: VotePublicCandidate;
  photo: string;
  onClose: () => void;
}) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const titleId = useId();
  const profile = candidate.publicProfile;
  const instagram = instagramUrl(candidate.instagramProfileUrl);

  useEffect(() => {
    const dialog = dialogRef.current;
    const previousFocus = document.activeElement;
    const previousOverflow = document.body.style.overflow;
    dialog?.showModal();
    document.body.style.overflow = "hidden";
    return () => {
      dialog?.close();
      document.body.style.overflow = previousOverflow;
      if (previousFocus instanceof HTMLElement) previousFocus.focus();
    };
  }, []);

  const details = [
    { label: "Hobi", value: profile?.hobbies, icon: Heart },
    { label: "Keahlian", value: profile?.skills, icon: Sparkles },
    { label: "Bahasa", value: profile?.languages, icon: Languages },
  ];

  return (
    <dialog
      ref={dialogRef}
      aria-labelledby={titleId}
      onCancel={(event) => { event.preventDefault(); onClose(); }}
      onClick={(event) => { if (event.target === event.currentTarget) onClose(); }}
      className="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-3xl border border-[#C8A24D]/30 bg-[#141310] p-0 text-[#F4F1EA] shadow-2xl backdrop:bg-black/80 backdrop:backdrop-blur-sm"
      style={{
        fontFamily: "var(--font-poppins)",
        backgroundImage: "radial-gradient(ellipse at top left, rgba(200,162,77,0.10), transparent 55%)",
        colorScheme: "dark",
        scrollbarWidth: "thin",
        scrollbarColor: "#74623E #141310",
      }}
    >
      <div className="relative p-6 sm:p-8">
        <button
          type="button"
          autoFocus
          aria-label="Tutup profil peserta"
          onClick={onClose}
          className="absolute right-3 top-3 z-10 flex h-10 w-10 items-center justify-center rounded-full border border-[#C8A24D]/20 bg-[#211E17] text-[#C8C2B5] transition-colors hover:border-[#D8B96E]/50 hover:bg-[#30291B] hover:text-[#F4D994] focus-visible:outline-2 focus-visible:outline-[#D8B96E]"
        >
          <X size={20} />
        </button>

        <div className="grid gap-6 sm:grid-cols-[190px_minmax(0,1fr)]">
          <div>
            <div className="relative mx-auto aspect-[3/4] w-full max-w-[220px] overflow-hidden rounded-2xl border border-[#C8A24D]/35 bg-[#1D1B16]">
              <Image
                src={photo}
                alt={`Foto ${candidate.name}`}
                fill
                unoptimized
                sizes="220px"
                className="object-cover object-top"
                onError={(event) => { event.currentTarget.src = "/default-avatar.svg"; }}
              />
            </div>
            {instagram && (
              <a
                href={instagram}
                target="_blank"
                rel="noopener noreferrer"
                className="mt-4 flex items-center justify-center gap-2 break-all rounded-xl border border-[#C8A24D]/30 bg-[#C8A24D]/10 px-3 py-3 text-sm text-[#E8CD8C] transition-colors hover:border-[#D8B96E]/50 hover:bg-[#C8A24D]/20 focus-visible:outline-2 focus-visible:outline-[#D8B96E]"
              >
                <Instagram size={18} className="shrink-0" />
                {candidate.instagramHandle || "Instagram Peserta"}
              </a>
            )}
          </div>

          <div className="min-w-0 space-y-6">
            <header className="pr-5">
              <p className="mb-2 text-sm uppercase tracking-widest text-[#D8B96E]">Profil Peserta</p>
              <h2 id={titleId} className="break-words text-2xl font-semibold leading-tight sm:text-3xl">{candidate.name}</h2>
              <div className="mt-3 flex flex-wrap gap-2 text-sm">
                <span className="rounded-full border border-[#C8C2B5]/20 bg-[#C8C2B5]/5 px-3 py-1 text-[#D6D3CD]">{candidate.number}</span>
                <span className="rounded-full border border-[#C8A24D]/35 bg-[#C8A24D]/15 px-3 py-1 text-[#E8CD8C]">{candidate.gender}</span>
              </div>
            </header>

            <section className="rounded-2xl border border-[#C8A24D]/20 bg-[#C8A24D]/[0.06] p-4">
              <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold text-[#D8B96E]">
                <GraduationCap size={18} /> Pendidikan
              </h3>
              <p className="break-words text-base leading-relaxed text-[#E4DFD3]">
                {candidate.education !== "-" ? candidate.education : "Belum diisi oleh peserta."}
              </p>
            </section>

            {details.map(({ label, value, icon: Icon }) => (
              <section key={label}>
                <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold text-[#D8B96E]">
                  <Icon size={17} /> {label}
                </h3>
                <p className={`whitespace-pre-wrap break-words text-base leading-relaxed ${value?.trim() ? "text-[#D6D3CD]" : "text-[#A8A49B]"}`}>
                  {value?.trim() || "Belum diisi oleh peserta."}
                </p>
              </section>
            ))}

            <section>
              <h3 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#D8B96E]">
                <Award size={18} /> Pengalaman & Prestasi
              </h3>
              <div className="ml-2 space-y-5 border-l border-[#C8A24D]/30 pl-5">
                {[
                  { label: "Pengalaman", value: profile?.experience },
                  { label: "Prestasi", value: profile?.achievement },
                ].map(({ label, value }) => (
                  <div key={label} className="relative">
                    <span aria-hidden="true" className="absolute -left-[25px] top-1.5 h-2 w-2 rounded-full bg-[#D8B96E]" />
                    <h4 className="mb-1 text-sm font-semibold text-[#E4DFD3]">{label}</h4>
                    <p className="whitespace-pre-wrap break-words text-base leading-relaxed text-[#BDB7AB]">
                      {value?.trim() || "Belum diisi oleh peserta."}
                    </p>
                  </div>
                ))}
              </div>
            </section>
          </div>
        </div>
      </div>
    </dialog>
  );
}
