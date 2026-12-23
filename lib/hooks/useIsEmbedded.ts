"use client";

import { useSyncExternalStore } from "react";

const subscribe = () => () => {};

// Worked out once per page load, so losing the query string later changes nothing.
let embedded: boolean | undefined;

function readEmbedded(): boolean {
  if (embedded === undefined) {
    embedded =
      new URLSearchParams(window.location.search).get("embed") === "1";
    try {
      if (embedded) window.sessionStorage.setItem("ggf_embed", "1");
      else embedded = window.sessionStorage.getItem("ggf_embed") === "1";
    } catch {
      // sessionStorage can be blocked in some iframe contexts — the query decides.
    }
  }
  return embedded;
}

// True when the app is loaded inside an embed (e.g. a WordPress iframe) via
// `?embed=1`. We remember it in sessionStorage so that client-side navigation
// or filtering — which can drop the query string — doesn't make the hidden
// header/footer reappear. False on the server, so normal visitors never flicker.
export function useIsEmbedded(): boolean {
  return useSyncExternalStore(subscribe, readEmbedded, () => false);
}
