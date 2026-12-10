"use client";

import { useState } from "react";
import { ProductImage } from "@/components/product/ProductImage";

export function Gallery({ images, title }: { images: { main: string; thumb: string }[]; title: string }) {
  const [active, setActive] = useState(0);
  const list = images.length > 0 ? images : [null];

  return (
    <div className={`grid gap-3 ${images.length > 1 ? "md:grid-cols-[72px_1fr]" : ""}`}>
      <div className="order-2 flex gap-2 overflow-x-auto md:order-1 md:flex-col md:overflow-visible">
        {images.length > 1 &&
          images.slice(0, 8).map((img, i) => (
            <button
              key={img.main}
              type="button"
              onClick={() => setActive(i)}
              aria-label={`Görsel ${i + 1}`}
              className={`relative aspect-square w-[60px] shrink-0 overflow-hidden rounded-[var(--radius-ctl)] bg-white md:w-full ${
                i === active ? "border-2 border-orange" : "border border-line"
              }`}
            >
              <ProductImage src={img.thumb} alt="" sizes="72px" className="p-1" />
            </button>
          ))}
      </div>
      <div className="relative order-1 aspect-square overflow-hidden rounded-[var(--radius-card)] border border-neutral-100 bg-white md:order-2">
        <ProductImage src={list[active]?.main ?? null} alt={title} sizes="(max-width: 768px) 100vw, 560px" priority className="p-4" />
      </div>
    </div>
  );
}
