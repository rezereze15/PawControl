import UserAvatar from "@/Components/UserAvatar";
import { CARD, doctor } from "../sales/salesFormat";
import { plural } from "./homeFormat";
import HomeLink from "./HomeLink";

/** What a staff member did today, one short line per kind of work ([] = nothing yet). */
function doneToday(member) {
    if (member.role === "veterinarian") {
        // The record statuses, finished work first: "3 Completed", "1 Ongoing".
        return ["Completed", "Ongoing", "Selected"]
            .filter((status) => member.visits[status] > 0)
            .map((status) => `${member.visits[status]} ${status}`);
    }
    return [
        member.payments > 0 && `${plural(member.payments, "payment")} taken`,
        member.reviews > 0 && `${plural(member.reviews, "booking")} reviewed`,
    ].filter(Boolean);
}

/** Active vets (first) and clerks, with what each has done today. Same sources as Staff Activity. */
export default function TeamToday({ team, onOpenActivity }) {
    return (<section className={`${CARD} flex min-w-0 flex-col gap-3`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Team today</h2>
        <p className="mt-1 text-xs text-gray-500">What each vet and clerk has done so far today</p>
      </div>

      {team.length === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No active vets or clerks yet.</p>) : (<ul className="flex flex-col gap-3">
          {team.map((member) => {
              const isVet = member.role === "veterinarian";
              const done = doneToday(member);
              return (<li key={member.id} className="flex items-center gap-3">
                  <span className="size-9 flex-none overflow-hidden rounded-full">
                    <UserAvatar photoUrl={member.photoUrl} name={member.name}/>
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-bold text-[#1a0a3c]">{isVet ? doctor(member.name) : member.name}</p>
                    <p className="text-xs text-gray-500">{isVet ? "Veterinarian" : "Clerk"}</p>
                  </div>
                  <p className="text-right text-xs text-gray-700">
                    {done.length === 0
                      ? <span className="text-gray-500">Nothing yet today</span>
                      : done.map((line) => <span key={line} className="block">{line}</span>)}
                  </p>
                </li>);
          })}
        </ul>)}

      <HomeLink onClick={onOpenActivity} className="-ml-3 mt-auto self-start">Open Staff Activity</HomeLink>
    </section>);
}
