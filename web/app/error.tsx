"use client";

import Link from "next/link";

export default function Error({ reset }: { error: Error & { digest?: string }; reset: () => void }) {
  return (
    <div className="mx-auto my-16 max-w-[520px] text-center">
      <h1 className="text-[22px] font-bold">Bir şeyler ters gitti</h1>
      <p className="mt-2 text-muted">Sayfa şu an yüklenemiyor. Birazdan tekrar dene.</p>
      <div className="mt-6 flex justify-center gap-3">
        <button type="button" onClick={reset} className="h-[46px] rounded-[var(--radius-ctl)] bg-orange px-6 font-semibold text-white hover:bg-orange-h">
          Tekrar dene
        </button>
        <Link href="/" className="inline-flex h-[46px] items-center rounded-[var(--radius-ctl)] border-[1.5px] border-ink px-6 font-semibold">
          Anasayfa
        </Link>
      </div>
    </div>
  );
}
