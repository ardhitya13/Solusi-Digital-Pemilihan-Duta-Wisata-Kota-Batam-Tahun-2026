"use client";

import dynamic from "next/dynamic";

const GuideBookViewer = dynamic(() => import("../components/GuideBookViewer"), {
  ssr: false,
});

/**
 * Halaman khusus `/about/panduan` untuk membaca buku panduan dalam mode viewer.
 */
export default function AboutGuidePage() {
  return <GuideBookViewer />;
}
