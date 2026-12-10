// Ürün açıklaması için sade beyaz liste. İçerik admin/AI kaynaklı ama tedarikçi HTML'i sızarsa diye.
const ALLOWED = new Set(["p", "ul", "ol", "li", "strong", "b", "em", "i", "br", "h3", "h4"]);

export function sanitizeHtml(html: string | null): string {
  if (!html) return "";
  return html
    .replace(/<(script|style|iframe|object|embed|noscript)[\s\S]*?<\/\1>/gi, "")
    .replace(/<!--[\s\S]*?-->/g, "")
    .replace(/<\/?([a-z0-9]+)\b[^>]*>/gi, (tag, name: string) => {
      const n = name.toLowerCase();
      if (!ALLOWED.has(n)) return "";
      return tag.startsWith("</") ? `</${n}>` : n === "br" ? "<br>" : `<${n}>`;
    });
}
