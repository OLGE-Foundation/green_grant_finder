import { ImageResponse } from "next/og";

// Social-share preview card (Open Graph + Twitter). Next wires this file into
// the page metadata automatically.
export const alt = "Green Grant Finder — approved green funding opportunities";
export const size = { width: 1200, height: 630 };
export const contentType = "image/png";

const SPROUT =
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">' +
  '<path d="M16 25.5V16.5" stroke="#fff" stroke-width="2.3" stroke-linecap="round"/>' +
  '<path d="M16 18C16 12 19 8.6 24 8C23.4 13.2 21 17 16 18Z" fill="#fff"/>' +
  '<path d="M16 18C16 12 13 8.6 8 8C8.6 13.2 11 17 16 18Z" fill="#fff" fill-opacity="0.9"/>' +
  "</svg>";

export default function OpengraphImage() {
  return new ImageResponse(
    (
      <div
        style={{
          width: "100%",
          height: "100%",
          display: "flex",
          flexDirection: "column",
          justifyContent: "center",
          padding: "84px",
          background: "linear-gradient(135deg,#065f46,#059669 55%,#34d399)",
          color: "#ffffff",
          fontFamily: "sans-serif",
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: "28px" }}>
          <div
            style={{
              display: "flex",
              width: "120px",
              height: "120px",
              borderRadius: "28px",
              background: "rgba(255,255,255,0.16)",
              alignItems: "center",
              justifyContent: "center",
            }}
          >
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              width={84}
              height={84}
              src={`data:image/svg+xml;utf8,${encodeURIComponent(SPROUT)}`}
              alt=""
            />
          </div>
          <div style={{ fontSize: "66px", fontWeight: 700 }}>
            Green Grant Finder
          </div>
        </div>
        <div
          style={{
            marginTop: "44px",
            fontSize: "36px",
            maxWidth: "920px",
            lineHeight: 1.3,
            color: "rgba(255,255,255,0.92)",
          }}
        >
          Find approved green funding opportunities by sector, region, and
          eligibility.
        </div>
      </div>
    ),
    { ...size },
  );
}
