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
    const timestampInfoToggles = Array.from(document.querySelectorAll(".timestamp-info-toggle"));
    const mapElement = document.getElementById("route-map");
    const mapStatus = document.getElementById("map-status");
    let map;
    let routeLine;
    let routeMarker;
    let lastLocationIndex = -1;
    let lastRouteIndex = -2;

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

    const activateDetailsTab = (tabsContainer, panelsContainer, selectedIndex, moveFocus = false) => {
        const tabs = Array.from(tabsContainer.querySelectorAll('[role="tab"]'));
        const panels = Array.from(panelsContainer.children);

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

    const renderTimestampDetails = () => {
        timestampInfoToggles.forEach((toggle) => {
            const entryIndex = Number(toggle.dataset.index);
            const entry = entries[entryIndex];
            const details = document.getElementById(toggle.getAttribute("aria-controls"));

            if (!entry || !details) {
                return;
            }

            const informationElement = details.querySelector(".timestamp-information");
            const inlineImages = details.querySelector(".timestamp-info-images");
            const tabsContainer = details.querySelector(".details-tabs");
            const panelsContainer = details.querySelector(".details-tab-panels");

            informationElement.textContent =
                entry.information || "Er is geen aanvullende informatie beschikbaar.";

            if (Array.isArray(entry.information_images)) {
                entry.information_images.forEach((image) => {
                    if (image.image_path) {
                        inlineImages.appendChild(createImageFigure(image, entry));
                    }
                });
            }

            if (Array.isArray(entry.images)) {
                entry.images.forEach((image) => {
                    if (!image.image_path) {
                        return;
                    }

                    const index = tabsContainer.children.length;
                    const tabId = `timestamp-${entryIndex}-tab-${index}`;
                    const panelId = `timestamp-${entryIndex}-panel-${index}`;
                    const tab = document.createElement("button");
                    tab.className = "details-tab";
                    tab.type = "button";
                    tab.id = tabId;
                    tab.setAttribute("role", "tab");
                    tab.setAttribute("aria-controls", panelId);
                    tab.setAttribute("aria-selected", String(index === 0));
                    tab.tabIndex = index === 0 ? 0 : -1;
                    tab.textContent = `${entry.id}${String.fromCharCode(97 + index)}`;
                    tab.addEventListener("click", () =>
                        activateDetailsTab(tabsContainer, panelsContainer, index)
                    );
                    tab.addEventListener("keydown", (event) => {
                        const tabs = Array.from(tabsContainer.querySelectorAll('[role="tab"]'));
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
                        activateDetailsTab(tabsContainer, panelsContainer, targetIndex, true);
                    });
                    tabsContainer.appendChild(tab);

                    const panel = document.createElement("div");
                    panel.id = panelId;
                    panel.setAttribute("role", "tabpanel");
                    panel.setAttribute("aria-labelledby", tabId);
                    panel.tabIndex = 0;
                    panel.hidden = index !== 0;
                    panel.appendChild(createImageFigure(image, entry));
                    panelsContainer.appendChild(panel);
                });
            }

            toggle.addEventListener("click", () => {
                const expanded = toggle.getAttribute("aria-expanded") === "true";
                toggle.setAttribute("aria-expanded", String(!expanded));
                details.hidden = expanded;
            });
        });
    };

    renderTimestampDetails();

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
