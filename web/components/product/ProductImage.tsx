import Image from "next/image";
import { Package } from "lucide-react";

/** Görsel yoksa nötr yer tutucu (kırık <img> yok). */
export function ProductImage({
  src,
  alt,
  sizes,
  priority = false,
  className = "",
}: {
  src: string | null;
  alt: string;
  sizes: string;
  priority?: boolean;
  className?: string;
}) {
  if (!src) {
    return (
      <div className={`grid h-full w-full place-items-center bg-white text-neutral-300 ${className}`} aria-hidden>
        <Package className="h-1/3 w-1/3" strokeWidth={1.2} />
      </div>
    );
  }
  return <Image src={src} alt={alt} fill sizes={sizes} priority={priority} className={`object-contain ${className}`} />;
}
