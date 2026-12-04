function setPhotoState(figure, state) {
  const image = figure.querySelector("img");
  const ready = state === "ready";
  figure.dataset.photoState = state;
  figure.setAttribute("aria-busy", String(state === "loading"));
  image.hidden = state === "empty" || !image.hasAttribute("src");
  figure.querySelector(".photo-placeholder").hidden = ready;
  figure.querySelector("figcaption").hidden = !ready;
}

function syncPhoto(figure, image) {
  if (!image.complete) {
    setPhotoState(figure, "loading");
  } else {
    setPhotoState(figure, image.naturalWidth > 0 ? "ready" : "empty");
  }
}

function displayPhoto(figure, photo) {
  const image = figure.querySelector("img");
  const caption = figure.querySelector("figcaption");
  const credit = caption.querySelector(".photo-credit");
  const platform = caption.querySelector(".photo-platform");

  credit.textContent = photo.credit;
  credit.href = photo.source;
  platform.hidden = !photo.platform;
  if (photo.platform) platform.querySelector("a").href = photo.platform;
  image.src = photo.url;
  syncPhoto(figure, image);
}

function updateLoadedPhoto(event) {
  if (!(event.target instanceof HTMLImageElement)) return;
  const figure = event.target.closest(".species-photo");
  if (figure) syncPhoto(figure, event.target);
}

document.addEventListener("load", updateLoadedPhoto, true);
document.addEventListener("error", updateLoadedPhoto, true);

async function loadCardPhoto(figure) {
  const taxon = figure.dataset.photoTaxon;
  delete figure.dataset.photoTaxon;
  try {
    const response = await fetch(`/species-photo/${taxon}`);
    const photo = response.ok ? await response.json() : null;
    if (photo) {
      displayPhoto(figure, { ...photo, url: photo.thumb });
      return;
    }
  } catch {
    // An unsuccessful lookup leaves the photo area blank.
  }
  setPhotoState(figure, "empty");
}

const photoObserver = "IntersectionObserver" in window ? new IntersectionObserver(items => {
  for (const item of items) {
    if (!item.isIntersecting) continue;
    photoObserver.unobserve(item.target);
    loadCardPhoto(item.target);
  }
}, { rootMargin: "150px" }) : null;

function preparePhotos(container) {
  for (const figure of container.querySelectorAll(".species-photo:not([data-photo-state])")) {
    if (figure.hasAttribute("data-photo-taxon")) {
      setPhotoState(figure, "loading");
      if (photoObserver) photoObserver.observe(figure);
      else loadCardPhoto(figure);
    } else {
      syncPhoto(figure, figure.querySelector("img"));
    }
  }
}

function setupHeroSlideshow() {
  const hero = document.querySelector("[data-hero-photos]");
  if (!hero) return;
  const photos = JSON.parse(hero.dataset.heroPhotos);
  const motion = matchMedia("(prefers-reduced-motion: reduce)");
  const caption = hero.querySelector(".caption");
  const controls = hero.querySelector(".hero-controls");
  const count = controls.querySelector(".hero-count");
  const previous = controls.querySelector("[data-hero-prev]");
  const next = controls.querySelector("[data-hero-next]");
  const playback = controls.querySelector("[data-hero-pause]");
  let [currentImage, incomingImage] = hero.querySelectorAll(".hero-slide");
  let currentIndex = 0;
  let playing = !motion.matches;
  let changing = false;
  let timer;

  function schedule() {
    clearTimeout(timer);
    if (!playing || changing || document.hidden) return;
    const nextIndex = (currentIndex + 1) % photos.length;
    incomingImage.src = photos[nextIndex].src;
    timer = setTimeout(() => show(nextIndex), 6500);
  }

  async function show(index) {
    if (changing) return;
    clearTimeout(timer);
    changing = previous.disabled = next.disabled = true;
    index = (index + photos.length) % photos.length;
    const photo = photos[index];
    try {
      if (incomingImage.getAttribute("src") !== photo.src) incomingImage.src = photo.src;
      await incomingImage.decode();
      incomingImage.classList.add("is-entering");
      const fadeDuration = parseFloat(getComputedStyle(hero).getPropertyValue("--hero-fade"));
      if (fadeDuration > 0) await new Promise(resolve => setTimeout(resolve, fadeDuration));
      currentImage.classList.remove("is-active");
      incomingImage.classList.replace("is-entering", "is-active");
      [currentImage, incomingImage] = [incomingImage, currentImage];
      currentIndex = index;
      caption.textContent = `${photo.label} · Unsplash`;
      caption.href = photo.credit;
      count.textContent = `${index + 1} / ${photos.length}`;
    } catch {
      // Keep the current photo visible if the next one cannot load.
    } finally {
      changing = previous.disabled = next.disabled = false;
      schedule();
    }
  }

  function updatePlayback() {
    playback.textContent = playing ? "Pause" : "Play";
    playback.setAttribute("aria-label", playing ? "Pause slideshow" : "Play slideshow");
    schedule();
  }

  previous.addEventListener("click", () => show(currentIndex - 1));
  next.addEventListener("click", () => show(currentIndex + 1));
  playback.addEventListener("click", () => {
    playing = !playing;
    updatePlayback();
  });
  motion.addEventListener("change", () => {
    playing = !motion.matches;
    updatePlayback();
  });
  document.addEventListener("visibilitychange", schedule);
  controls.hidden = false;
  updatePlayback();
}

function setupSearchSuggestions() {
  const form = document.querySelector(".search");
  if (!form) return;
  const input = form.elements.q;
  const dropdown = form.querySelector(".search-suggestions");
  const list = dropdown.querySelector("[role='listbox']");
  const status = dropdown.querySelector(".suggestion-status");
  let request;
  let timer;
  let selected = -1;

  input.setAttribute("role", "combobox");
  input.setAttribute("aria-autocomplete", "list");
  input.setAttribute("aria-controls", list.id);
  input.setAttribute("aria-expanded", "false");

  function clearSuggestions() {
    clearTimeout(timer);
    request?.abort();
    list.replaceChildren();
    selected = -1;
    input.removeAttribute("aria-activedescendant");
  }

  function close() {
    clearSuggestions();
    dropdown.hidden = true;
    input.setAttribute("aria-expanded", "false");
  }

  function makeOption(entry, index) {
    const item = document.createElement("li");
    item.setAttribute("role", "presentation");
    const link = document.createElement("a");
    link.className = "suggestion-option";
    link.id = `species-option-${index}`;
    link.href = entry.url;
    link.tabIndex = -1;
    link.setAttribute("role", "option");
    link.setAttribute("aria-selected", "false");

    const image = document.createElement("img");
    image.alt = "";
    const text = document.createElement("span");
    text.className = "suggestion-text";
    const title = document.createElement("span");
    title.className = "suggestion-title";
    title.textContent = entry.title;
    const scientific = document.createElement("i");
    scientific.className = "suggestion-scientific";
    scientific.textContent = entry.scientific;
    const credit = document.createElement("small");
    credit.className = "suggestion-credit";
    credit.textContent = entry.credit || "";
    credit.hidden = !entry.credit;
    function showPlaceholder() {
      image.classList.add("suggestion-placeholder");
      image.src = "/favicon.png";
      credit.hidden = true;
    }
    if (entry.photo) {
      image.addEventListener("error", showPlaceholder, { once: true });
      image.src = entry.photo;
    } else {
      showPlaceholder();
    }

    text.append(title, scientific, credit);
    link.append(image, text);
    item.append(link);
    return item;
  }

  function refresh(delay = 0) {
    clearSuggestions();
    dropdown.hidden = false;
    input.setAttribute("aria-expanded", "true");
    status.textContent = "Finding species…";
    const params = new URLSearchParams({ q: input.value.trim(), group: form.elements.group.value });
    timer = setTimeout(async () => {
      request = new AbortController();
      const { signal } = request;
      try {
        const response = await fetch(`/species-suggestions?${params}`, { signal });
        if (!response.ok) throw new Error("Species suggestions unavailable");
        const entries = await response.json();
        if (signal.aborted) return;
        list.append(...entries.map(makeOption));
        status.textContent = entries.length ? "" : "No matching species.";
      } catch {
        if (!signal.aborted) status.textContent = "Suggestions are temporarily unavailable.";
      }
    }, delay);
  }

  function open() {
    if (dropdown.hidden) refresh();
  }

  input.addEventListener("focus", open);
  input.addEventListener("click", open);
  input.addEventListener("input", () => refresh(220));
  input.addEventListener("keydown", event => {
    switch (event.key) {
      case "Escape":
        if (!dropdown.hidden) {
          event.preventDefault();
          close();
        }
        break;
      case "ArrowDown":
      case "ArrowUp": {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        open();
        const options = list.querySelectorAll("[role='option']");
        if (!options.length) return;
        options[selected]?.setAttribute("aria-selected", "false");
        const step = event.key === "ArrowDown" ? 1 : -1;
        selected = selected < 0 ? (step > 0 ? 0 : options.length - 1) : Math.max(0, Math.min(options.length - 1, selected + step));
        const option = options[selected];
        option.setAttribute("aria-selected", "true");
        input.setAttribute("aria-activedescendant", option.id);
        option.scrollIntoView({ block: "nearest" });
        break;
      }
      case "Enter": {
        const option = list.querySelector("[aria-selected='true']");
        if (option) {
          event.preventDefault();
          location.assign(option.href);
        }
        break;
      }
    }
  });
  form.addEventListener("submit", close);
  form.addEventListener("focusout", event => {
    if (event.relatedTarget && !form.contains(event.relatedTarget)) close();
  });
  document.addEventListener("pointerdown", event => {
    if (!dropdown.hidden && !form.contains(event.target)) close();
  });
}

function setupBrowse() {
  const form = document.querySelector(".search");
  if (!form) return;
  const collection = document.querySelector(".collection");
  const filters = collection.querySelector(".filters");
  const results = collection.querySelector(".results");
  const grid = collection.querySelector(".grid");
  const pageSpinner = collection.querySelector(".page-spinner");
  const pagination = collection.querySelector(".pagination");
  const search = form.elements.q;
  let timer;
  let request;
  function loadAtBottom() {
    if (timer || grid.hasAttribute("aria-busy")) return;
    const next = pagination.querySelector("[data-more]");
    const viewport = document.scrollingElement;
    const remaining = viewport.scrollHeight - viewport.clientHeight - viewport.scrollTop;
    if (next?.hidden && remaining <= 2) {
      load(next.href, true);
    }
  }

  window.addEventListener("scroll", loadAtBottom, { passive: true });
  window.addEventListener("resize", loadAtBottom);
  requestAnimationFrame(loadAtBottom);

  function searchUrl() {
    const url = new URL("/", location.origin);
    const query = search.value.trim();
    const group = form.elements.group.value;
    if (query) url.searchParams.set("q", query);
    if (group) url.searchParams.set("group", group);
    return url;
  }

  async function load(url, append = false, historyMode = "pushState") {
    clearTimeout(timer);
    timer = undefined;
    request?.abort();
    request = new AbortController();
    const { signal } = request;
    grid.setAttribute("aria-busy", "true");
    pageSpinner.hidden = !append;
    results.textContent = append ? "Loading more species…" : "Loading species from iNaturalist…";
    const next = pagination.querySelector("[data-more]");
    if (next) next.setAttribute("aria-disabled", "true");
    try {
      const response = await fetch(url, { signal });
      if (!response.ok) throw new Error("Species results unavailable");
      const html = new DOMParser().parseFromString(await response.text(), "text/html");
      if (signal.aborted) return;
      const incoming = html.querySelector("#species-grid");
      const result = html.querySelector(".results");
      const pages = html.querySelector(".pagination");
      if (!incoming || !result || !pages) throw new Error("Missing species results");
      if (append) {
        if (pages.querySelector("[data-retry]")) throw new Error("More species unavailable");
        grid.append(...incoming.querySelectorAll(".card"));
        const start = Number(grid.dataset.start);
        const end = start + grid.childElementCount - 1;
        results.textContent = `Showing ${start.toLocaleString("en")}–${end.toLocaleString("en")} of ${Number(incoming.dataset.total).toLocaleString("en")} species`;
        const more = pages.querySelector("[data-more]");
        if (next && more) {
          next.href = more.getAttribute("href");
          next.textContent = more.textContent;
          next.hidden = true;
        } else {
          if (next === document.activeElement) {
            results.tabIndex = -1;
            results.focus({ preventScroll: true });
          }
          next?.remove();
        }
      } else {
        for (const figure of grid.querySelectorAll("[data-photo-taxon]")) photoObserver?.unobserve(figure);
        grid.replaceChildren(...incoming.children);
        grid.dataset.start = incoming.dataset.start;
        filters.replaceChildren(...html.querySelector(".filters").children);
        pagination.replaceChildren(...pages.children);
        results.textContent = result.textContent;
        if (String(url) !== location.href) history[historyMode](null, "", url);
      }
      preparePhotos(grid);
      requestAnimationFrame(loadAtBottom);
    } catch {
      if (signal.aborted) return;
      results.textContent = append
        ? "More species could not be loaded. Retry to continue browsing."
        : "Species could not be loaded. Submit your search to retry.";
      if (append && next) {
        next.textContent = "Retry";
        next.hidden = false;
      }
    } finally {
      if (!signal.aborted) {
        grid.removeAttribute("aria-busy");
        pageSpinner.hidden = true;
        next?.removeAttribute("aria-disabled");
      }
    }
  }

  search.addEventListener("input", () => {
    request?.abort();
    pageSpinner.hidden = true;
    clearTimeout(timer);
    timer = setTimeout(() => load(searchUrl(), false, "replaceState"), 550);
  });
  form.addEventListener("submit", event => {
    event.preventDefault();
    const url = searchUrl();
    url.hash = "species";
    collection.scrollIntoView();
    load(url);
  });
  collection.addEventListener("click", event => {
    const link = event.target.closest("a[data-group], a[data-more]");
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (link.getAttribute("aria-disabled") === "true") return;
    if (link.hasAttribute("data-more")) {
      load(link.href, true);
    } else {
      form.elements.group.value = link.dataset.group === "All" ? "" : link.dataset.group;
      const url = searchUrl();
      url.hash = "species";
      load(url);
    }
  });
  window.addEventListener("popstate", () => {
    const params = new URLSearchParams(location.search);
    search.value = params.get("q") || "";
    form.elements.group.value = params.get("group") || "";
    load(location.href, false, "replaceState");
  });
}

function setupGallery() {
  const gallery = document.querySelector(".gallery");
  if (!gallery) return;
  const track = gallery.querySelector(".thumbnails");
  const thumbnails = [...track.querySelectorAll(".thumbnail")];
  const main = document.querySelector(".main-photo");
  const controls = gallery.querySelector(".gallery-controls");
  const previous = controls.querySelector('[data-step="-1"]');
  const next = controls.querySelector('[data-step="1"]');
  let current = 0;
  controls.hidden = thumbnails.length < 2;
  previous.disabled = true;

  function select(index) {
    thumbnails[current].removeAttribute("aria-current");
    current = index;
    const selected = thumbnails[current];
    selected.setAttribute("aria-current", "true");
    displayPhoto(main, { ...selected.dataset, url: selected.href });
    previous.disabled = current === 0;
    next.disabled = current === thumbnails.length - 1;
    selected.scrollIntoView({ block: "nearest", inline: "nearest" });
  }

  for (const [index, thumbnail] of thumbnails.entries()) {
    thumbnail.addEventListener("click", event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      select(index);
    });
  }
  previous.addEventListener("click", () => select(current - 1));
  next.addEventListener("click", () => select(current + 1));
}

async function animateFavicon() {
  const icon = document.querySelector("[data-animated-favicon]");
  const motion = matchMedia("(prefers-reduced-motion: no-preference)");
  if (!icon || !motion.matches || !("ImageDecoder" in window)) return;

  const canvas = document.createElement("canvas");
  canvas.width = canvas.height = 32;
  const context = canvas.getContext("2d");
  if (!context) return;

  // Some browsers only display the first frame of a GIF in the tab.
  const frames = [];
  let decoder;
  try {
    const response = await fetch(icon.href);
    if (!response.ok) return;
    decoder = new ImageDecoder({ type: "image/gif", data: await response.arrayBuffer() });
    await decoder.tracks.ready;
    for (let frameIndex = 0; frameIndex < decoder.tracks.selectedTrack.frameCount; frameIndex++) {
      const { image } = await decoder.decode({ frameIndex });
      context.clearRect(0, 0, 32, 32);
      context.drawImage(image, 0, 0);
      frames.push({ url: canvas.toDataURL(), delay: image.duration ? image.duration / 1000 : 120 });
      image.close();
    }
  } catch {
    return;
  } finally {
    decoder?.close();
  }
  if (frames.length < 2) return;

  let timer;
  function showFrame(index = 0) {
    if (document.hidden || !motion.matches) return;
    const frame = frames[index];
    icon.type = "image/png";
    icon.href = frame.url;
    timer = setTimeout(() => showFrame((index + 1) % frames.length), frame.delay);
  }

  function resume() {
    clearTimeout(timer);
    showFrame();
  }
  document.addEventListener("visibilitychange", resume);
  motion.addEventListener("change", resume);
  showFrame();
}

preparePhotos(document);
setupHeroSlideshow();
setupSearchSuggestions();
setupBrowse();
setupGallery();
animateFavicon();
