import { useEffect, useState } from "react";
import { Field } from "@/Components/AuthUi";
import { cx, inputClass, ui } from "@/Components/authStyles";

/**
 * Philippine places from the PSGC API (the government's official list of provinces, cities
 * and barangays): free, no key, called from the browser. https://psgc.gitlab.io/api/
 */
const PSGC = "https://psgc.gitlab.io/api";

/** Metro Manila (NCR) has no provinces, so it is offered as one; its cities hang off the region. */
const METRO_MANILA = { code: "NCR", name: "Metro Manila" };
const NCR_REGION = "130000000";

/** One request per URL for the whole visit (both sign-up forms share it). */
const cache = new Map();
function load(path) {
    if (!cache.has(path)) {
        const request = fetch(`${PSGC}${path}`, { headers: { Accept: "application/json" } })
            .then((response) => {
                if (!response.ok) throw new Error(`PSGC ${response.status}`);
                return response.json();
            })
            .then((places) => places
                .map(({ code, name }) => ({ code, name }))
                .sort((a, b) => a.name.localeCompare(b.name, "en", { numeric: true })));
        // A failed request may be tried again later.
        request.catch(() => cache.delete(path));
        cache.set(path, request);
    }
    return cache.get(path);
}

const citiesPath = (province) => (province === METRO_MANILA.code
    ? `/regions/${NCR_REGION}/cities-municipalities/`
    : `/provinces/${province}/cities-municipalities/`);

/** [list, status] for a PSGC path; null path = nothing to load yet. status: idle, loading, done or error. */
function usePlaces(path) {
    const [state, setState] = useState({ path: null, places: [], status: "idle" });
    useEffect(() => {
        if (!path) return undefined;
        let current = true;
        setState({ path, places: [], status: "loading" });
        load(path).then(
            (places) => current && setState({ path, places, status: "done" }),
            () => current && setState({ path, places: [], status: "error" }),
        );
        return () => { current = false; };
    }, [path]);
    // Until the effect runs for a new path, report it as loading (never the old list).
    if (!path) return [[], "idle"];
    return state.path === path ? [state.places, state.status] : [[], "loading"];
}

const selectClass = (invalid) => inputClass(invalid, "cursor-pointer pr-10 disabled:cursor-not-allowed disabled:bg-[#f7f6fb] disabled:text-[#9096a5]");

function PlaceSelect({ id, label, value, onChange, places, status, placeholder, waitingFor, error }) {
    const disabled = status !== "done";
    const first = status === "loading" ? "Loading…" : status === "idle" ? `Choose a ${waitingFor} first` : placeholder;
    return (<Field id={id} label={label} required error={error}>
      <select id={id} className={selectClass(Boolean(error))} value={value} onChange={(event) => onChange(event.target.value)} disabled={disabled} required aria-invalid={Boolean(error)} aria-describedby={error ? `${id}-error` : undefined}>
        <option value="">{first}</option>
        {places.map((place) => (<option key={place.code} value={place.code}>{place.name}</option>))}
      </select>
    </Field>);
}

/**
 * Address for the sign-up forms (RegisterForm, CompleteProfileModal): province, city or
 * municipality and barangay picked from PSGC, plus house no. and street typed in. Sends one
 * line to the form, e.g. "12 Rizal St., Barangay 1, City of Manila, Metro Manila", so the
 * server still gets a single `address`. If PSGC can't be reached, or the person asks to,
 * it falls back to a plain text box.
 *
 * @param idPrefix  prefix for the inputs' ids (two forms can be on one page)
 * @param value     the form's address (used by the plain text box)
 * @param onChange  called with the whole address line
 * @param error     the server's error for `address`
 */
export default function AddressPicker({ idPrefix, value, onChange, error }) {
    const [manual, setManual] = useState(false);
    const [province, setProvince] = useState("");
    const [city, setCity] = useState("");
    const [barangay, setBarangay] = useState("");
    const [street, setStreet] = useState("");

    const [provinceList, provinceStatus] = usePlaces("/provinces/");
    const provinces = provinceStatus === "done" ? [METRO_MANILA, ...provinceList] : [];
    const [cities, cityStatus] = usePlaces(province ? citiesPath(province) : null);
    const [barangays, barangayStatus] = usePlaces(city ? `/cities-municipalities/${city}/barangays/` : null);

    // The API is down: type the address instead.
    const unavailable = [provinceStatus, cityStatus, barangayStatus].includes("error");
    const typing = manual || unavailable;

    // The picked parts, as one line for the form (empty until every part is there).
    useEffect(() => {
        if (typing) return;
        const name = (list, code) => list.find((place) => place.code === code)?.name;
        const parts = [street.trim(), name(barangays, barangay), name(cities, city), name(provinces, province)];
        onChange(parts.every(Boolean) ? parts.join(", ") : "");
        // provinces is rebuilt every render; its contents only change with provinceList.
    }, [typing, street, province, city, barangay, provinceList, cities, barangays]);

    if (typing) {
        return (<Field id={`${idPrefix}-address`} label="Address" required error={error}>
        <input id={`${idPrefix}-address`} type="text" autoComplete="street-address" placeholder="House no., street, barangay, city, province" required maxLength={255} className={inputClass(Boolean(error))} value={value} onChange={(event) => onChange(event.target.value)} aria-invalid={Boolean(error)} aria-describedby={error ? `${idPrefix}-address-error` : undefined}/>
        {unavailable && !manual && <p className="mt-1.5 text-[13px] text-[#5d6475]">We couldn't load the list of places, so please type your full address.</p>}
      </Field>);
    }

    return (<fieldset className="m-0 min-w-0 border-0 p-0">
      <legend className="sr-only">Address</legend>
      <div className={cx(ui.grid2, "mb-4")}>
        <PlaceSelect id={`${idPrefix}-province`} label="Province" value={province} onChange={(code) => { setProvince(code); setCity(""); setBarangay(""); }} places={provinces} status={provinceStatus} placeholder="Select province"/>
        <PlaceSelect id={`${idPrefix}-city`} label="City / Municipality" value={city} onChange={(code) => { setCity(code); setBarangay(""); }} places={cities} status={cityStatus} placeholder="Select city or municipality" waitingFor="province"/>
      </div>
      <div className={ui.grid2}>
        <PlaceSelect id={`${idPrefix}-barangay`} label="Barangay" value={barangay} onChange={setBarangay} places={barangays} status={barangayStatus} placeholder="Select barangay" waitingFor="city"/>
        <Field id={`${idPrefix}-street`} label="House no. & street" required error={error}>
          <input id={`${idPrefix}-street`} type="text" autoComplete="address-line1" placeholder="e.g. 12 Rizal St., Phase 2" required maxLength={150} className={inputClass(Boolean(error))} value={street} onChange={(event) => setStreet(event.target.value)} aria-invalid={Boolean(error)} aria-describedby={error ? `${idPrefix}-street-error` : undefined}/>
        </Field>
      </div>
      <p className="mt-1.5 text-[13px] text-[#5d6475]">
        Can't find your place?{" "}
        <button type="button" className={ui.linkButton} onClick={() => { setManual(true); onChange(""); }}>Type your address instead</button>
      </p>
    </fieldset>);
}
