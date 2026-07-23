"use client";

import { useEffect, useState } from "react";

// True when the app is loaded inside an embed (e.g. a WordPress iframe) via
// `?embed=1`. We remember it in sessionStorage so that client-side navigation
// or filtering — which can drop the query string — doesn't make the hidden
// header/footer reappear. Defaults to false so normal visitors never flicker.
export function useIsEmbedded(): boolean {
  const [embedded, setEmbedded] = useState(false);

  useEffect(() => {
    try {
      const inQuery =
        new URLSearchParams(window.location.search).get("embed") === "1";
      const remembered = window.sessionStorage.getItem("ggf_embed") === "1";
      if (inQuery) window.sessionStorage.setItem("ggf_embed", "1");
      setEmbedded(inQuery || remembered);
    } catch {
      // sessionStorage can be blocked in some iframe contexts — fall back to the query.
      setEmbedded(
        new URLSearchParams(window.location.search).get("embed") === "1",
      );
    }
  }, []);

  return embedded;
}
