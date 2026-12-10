"use client";

import { useState } from "react";

export function ProductTabs({ descriptionHtml, attributes }: { descriptionHtml: string; attributes: Record<string, string> }) {
  const entries = Object.entries(attributes).filter(([, v]) => v !== "" && v !== null);
  const tabs = [
    { key: "desc", label: "Açıklama" },
    ...(entries.length > 0 ? [{ key: "spec", label: "Özellikler" }] : []),
    { key: "return", label: "İade koşulları" },
  ];
  const [tab, setTab] = useState("desc");

  return (
    <section className="mt-6 rounded-2xl border border-line bg-white">
      <div className="no-scrollbar flex gap-7 overflow-x-auto border-b border-line px-6" role="tablist">
        {tabs.map((t) => (
          <button
            key={t.key}
            type="button"
            role="tab"
            aria-selected={tab === t.key}
            onClick={() => setTab(t.key)}
            className={`h-[52px] whitespace-nowrap border-b-2 text-[14px] font-semibold ${tab === t.key ? "border-orange text-ink" : "border-transparent text-muted"}`}
          >
            {t.label}
          </button>
        ))}
      </div>
      <div className="max-w-[760px] p-6 text-[14px] leading-[1.7] text-neutral-700">
        {tab === "desc" &&
          (descriptionHtml ? <div className="prose-gb" dangerouslySetInnerHTML={{ __html: descriptionHtml }} /> : <p className="text-muted">Açıklama yakında eklenecek.</p>)}
        {tab === "spec" && (
          <dl className="grid gap-x-8 md:grid-cols-2">
            {entries.map(([k, v]) => (
              <div key={k} className="flex justify-between gap-4 border-b border-neutral-100 py-2.5 text-[13px]">
                <dt className="text-muted">{k}</dt>
                <dd className="text-right">{String(v)}</dd>
              </div>
            ))}
          </dl>
        )}
        {tab === "return" && (
          <div className="prose-gb">
            <p>Ürünü teslim aldığın tarihten itibaren <strong>14 gün</strong> içinde, kullanılmamış ve yeniden satılabilir durumda olması koşuluyla iade edebilirsin.</p>
            <ul>
              <li>İade talebini hesabından ya da destek hattımızdan oluşturabilirsin.</li>
              <li>Ürün bize ulaşıp kontrol edildikten sonra ücret iadesi ödeme yönteminle yapılır.</li>
              <li>Hijyen nedeniyle ambalajı açılmış kişisel bakım ürünleri iade edilemez.</li>
            </ul>
          </div>
        )}
      </div>
    </section>
  );
}
