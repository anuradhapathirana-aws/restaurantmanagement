/*
 * Rail badges (spec §0.4): Tables = occupied tables (F6), Kitchen = tickets not served (F5),
 * connection = tickets waiting to upload (F13). Features set them; the rail only shows them.
 */
import { create } from 'zustand'

export interface RailBadges {
  tables: number
  kitchen: number
  waiting: number
}

export const useRailBadges = create<RailBadges>(() => ({ tables: 0, kitchen: 0, waiting: 0 }))
