(() => {
    const video = document.getElementById("oudegracht-video");
    const entries = Array.isArray(window.videoTimestamps)
        ? window.videoTimestamps.map((entry) => ({
            ...entry,
            seconds: Number(entry.video_time_seconds),
            latitude: entry.latitude === null ? null : Number(entry.latitude),
            longitude: entry.longitude === null ? null : Number(entry.longitude)
        }))
        : [];
    const timestampButtons = Array.from(document.querySelectorAll(".timestamp-button"));
    const titleElement = document.getElementById("details-title");
    const informationElement = document.getElementById("details-information");
    const detailsToggle = document.getElementById("details-toggle");
    const detailsContent = document.getElementById("details-content");
    const detailsInlineImages = document.getElementById("details-inline-images");
    const detailsTabs = document.getElementById("details-tabs");
    const detailsTabPanels = document.getElementById("details-tab-panels");
    const mapElement = document.getElementById("route-map");
    const mapStatus = document.getElementById("map-status");
    let map;
    let routeLine;
    let routeMarker;
    let lastLocationIndex = -1;
    let lastRouteIndex = -2;
    let lastDetailsIndex = -2;

    detailsToggle.addEventListener("click", () => {
        const expanded = detailsToggle.getAttribute("aria-expanded") === "true";
        detailsToggle.setAttribute("aria-expanded", String(!expanded));
        detailsContent.hidden = expanded;
    });

    const hasLocation = (entry) =>
        Number.isFinite(entry.latitude) &&
        Number.isFinite(entry.longitude) &&
        entry.latitude >= -90 &&
        entry.latitude <= 90 &&
        entry.longitude >= -180 &&
        entry.longitude <= 180;

    const locations = entries
        .map((entry, index) => ({ entry, index }))
        .filter(({ entry }) => hasLocation(entry));

    const createImageFigure = (image, entry) => {
        const figure = document.createElement("figure");
        const imageElement = document.createElement("img");
        imageElement.src = image.image_path;
        imageElement.alt = image.caption || `Afbeelding bij ${entry.title || "dit moment"}`;
        imageElement.loading = "lazy";
        figure.appendChild(imageElement);

        if (image.caption) {
            const caption = document.createElement("figcaption");
            caption.textContent = image.caption;
            figure.appendChild(caption);
        }

        return figure;
    };

    if (mapElement && window.L) {
        map = L.map(mapElement, { scrollWheelZoom: false }).setView([52.09, 5.12], 14);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);

        if (locations.length > 0) {
            const route = locations.map(({ entry }) => [entry.latitude, entry.longitude]);
            routeLine = L.polyline([], { color: "#b7a95d", weight: 4, opacity: 0.85 }).addTo(map);
            if (route.length > 1) {
                map.fitBounds(route, { padding: [20, 20] });
            } else {
                map.setView(route[0], 16);
            }
            mapStatus.textContent = "Start of selecteer een moment om de locatie te bekijken.";
        } else {
            mapStatus.textContent = "Er zijn nog geen locatiegegevens beschikbaar.";
        }
    } else if (mapStatus) {
        mapStatus.textContent = "De kaart kon niet worden geladen.";
    }

    const updateLocation = (latestIndex) => {
        let locationIndex = -1;
        for (let index = 0; index <= latestIndex; index += 1) {
            if (hasLocation(entries[index])) {
                locationIndex = index;
            }
        }

        if (!map) {
            return;
        }

        if (routeLine && latestIndex !== lastRouteIndex) {
            const routeToHere = locations
                .filter(({ index }) => index <= latestIndex)
                .map(({ entry }) => [entry.latitude, entry.longitude]);
            routeLine.setLatLngs(routeToHere);
            lastRouteIndex = latestIndex;
        }

        if (locationIndex === -1) {
            if (lastLocationIndex !== -1 && routeMarker) {
                map.removeLayer(routeMarker);
                routeMarker = null;
            }
            lastLocationIndex = -1;
            mapStatus.textContent = latestIndex === -1
                ? "Start of selecteer een moment om de locatie te bekijken."
                : "Er is voor dit moment nog geen locatie vastgelegd.";
            return;
        }

        if (locationIndex !== lastLocationIndex) {
            lastLocationIndex = locationIndex;
            const entry = entries[locationIndex];
            const position = [entry.latitude, entry.longitude];
            const popupContent = document.createElement("span");
            popupContent.textContent = entry.title || "Locatie langs de Oude Gracht";
            if (routeMarker) {
                routeMarker.setLatLng(position);
                routeMarker.setPopupContent(popupContent);
            } else {
                routeMarker = L.marker(position).addTo(map).bindPopup(popupContent);
            }
            map.panTo(position);
        }

        if (locationIndex !== -1) {
            const entry = entries[locationIndex];
            mapStatus.textContent =
                `Locatie bij ${entry.title || "dit moment"}: ` +
                `${entry.latitude.toFixed(5)}, ${entry.longitude.toFixed(5)}`;
        }
    };

    const activateDetailsTab = (selectedIndex, moveFocus = false) => {
        const tabs = Array.from(detailsTabs.querySelectorAll('[role="tab"]'));
        const panels = Array.from(detailsTabPanels.children);

        tabs.forEach((tab, index) => {
            const isSelected = index === selectedIndex;
            tab.setAttribute("aria-selected", String(isSelected));
            tab.tabIndex = isSelected ? 0 : -1;
            panels[index].hidden = !isSelected;
        });

        if (moveFocus) {
            tabs[selectedIndex].focus();
        }
    };

    const updateDetails = (latestIndex) => {
        if (latestIndex === lastDetailsIndex) {
            return;
        }
        lastDetailsIndex = latestIndex;
        detailsToggle.setAttribute("aria-expanded", "false");
        detailsContent.hidden = true;
        detailsInlineImages.replaceChildren();
        detailsTabs.replaceChildren();
        detailsTabPanels.replaceChildren();

        if (latestIndex === -1) {
            titleElement.textContent = "Kies een tijdstip";
            informationElement.textContent =
                "Selecteer een moment om meer over deze plek te ontdekken.";
            detailsToggle.disabled = true;
            return;
        }

        const entry = entries[latestIndex];
        titleElement.textContent = entry.title || "Moment in de film";
        informationElement.textContent =
            entry.information || "Er is geen aanvullende informatie beschikbaar.";
        detailsToggle.disabled = false;

        if (Array.isArray(entry.information_images)) {
            entry.information_images.forEach((image) => {
                if (image.image_path) {
                    detailsInlineImages.appendChild(createImageFigure(image, entry));
                }
            });
        }

        if (!Array.isArray(entry.images)) {
            return;
        }

        entry.images.forEach((image) => {
            if (!image.image_path) {
                return;
            }

            const index = detailsTabs.children.length;
            const tabId = `details-tab-${latestIndex}-${index}`;
            const panelId = `details-tab-panel-${latestIndex}-${index}`;
            const tab = document.createElement("button");
            tab.className = "details-tab";
            tab.type = "button";
            tab.id = tabId;
            tab.setAttribute("role", "tab");
            tab.setAttribute("aria-controls", panelId);
            tab.setAttribute("aria-selected", String(index === 0));
            tab.tabIndex = index === 0 ? 0 : -1;
            tab.textContent = `${entry.id}${String.fromCharCode(97 + index)}`;
            tab.addEventListener("click", () => activateDetailsTab(index));
            tab.addEventListener("keydown", (event) => {
                const tabs = Array.from(detailsTabs.querySelectorAll('[role="tab"]'));
                let targetIndex = index;
                if (event.key === "ArrowRight") {
                    targetIndex = (index + 1) % tabs.length;
                } else if (event.key === "ArrowLeft") {
                    targetIndex = (index - 1 + tabs.length) % tabs.length;
                } else if (event.key === "Home") {
                    targetIndex = 0;
                } else if (event.key === "End") {
                    targetIndex = tabs.length - 1;
                } else {
                    return;
                }
                event.preventDefault();
                activateDetailsTab(targetIndex, true);
            });
            detailsTabs.appendChild(tab);

            const panel = document.createElement("div");
            panel.id = panelId;
            panel.setAttribute("role", "tabpanel");
            panel.setAttribute("aria-labelledby", tabId);
            panel.tabIndex = 0;
            panel.hidden = index !== 0;

            panel.appendChild(createImageFigure(image, entry));
            detailsTabPanels.appendChild(panel);
        });
    };

    const updateSelection = (currentTime) => {
        let latestIndex = -1;
        for (let index = 0; index < entries.length; index += 1) {
            if (entries[index].seconds > currentTime) {
                break;
            }
            latestIndex = index;
        }

        timestampButtons.forEach((button, index) => {
            const active = index === latestIndex;
            button.classList.toggle("is-active", active);
            if (active) {
                button.setAttribute("aria-current", "time");
            } else {
                button.removeAttribute("aria-current");
            }
        });

        updateDetails(latestIndex);
        updateLocation(latestIndex);
    };

    timestampButtons.forEach((button) => {
        button.addEventListener("click", () => {
            const index = Number(button.dataset.index);
            const entry = entries[index];
            if (!entry || !Number.isFinite(entry.seconds) || entry.seconds < 0) {
                return;
            }
            video.currentTime = entry.seconds;
            updateSelection(entry.seconds);
        });
    });

    if (video) {
        video.addEventListener("timeupdate", () => updateSelection(video.currentTime));
        video.addEventListener("seeked", () => updateSelection(video.currentTime));
        video.addEventListener("loadedmetadata", () => updateSelection(video.currentTime));
        updateSelection(video.currentTime);
    }
})();
