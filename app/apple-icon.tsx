import { ImageResponse } from "next/og";

// Full-bleed square (iOS applies its own rounded mask), so no transparent
// corners here — just the emerald field with the white sprout.
export const size = { width: 180, height: 180 };
export const contentType = "image/png";

const SPROUT =
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">' +
  '<path d="M16 25.5V16.5" stroke="#fff" stroke-width="2.3" stroke-linecap="round"/>' +
  '<path d="M16 18C16 12 19 8.6 24 8C23.4 13.2 21 17 16 18Z" fill="#fff"/>' +
  '<path d="M16 18C16 12 13 8.6 8 8C8.6 13.2 11 17 16 18Z" fill="#fff" fill-opacity="0.9"/>' +
  "</svg>";

export default function AppleIcon() {
  return new ImageResponse(
    (
      <div
        style={{
          width: "100%",
          height: "100%",
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          background: "linear-gradient(135deg,#34D399,#059669)",
        }}
      >
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          width={132}
          height={132}
          src={`data:image/svg+xml;utf8,${encodeURIComponent(SPROUT)}`}
          alt=""
        />
      </div>
    ),
    { ...size },
  );
}
