import {test,expect} from 'vitest'
import {upcoming} from './capacity'
test('capacity panel excludes closed time windows in Bangkok',()=>{
 const data=['08:00','09:00','10:00','24:00'].map(end=>({end,date:'2026-12-24'}))
 expect(upcoming(data,new Date('2026-12-24T02:00Z'))).toEqual(data.slice(2))
 expect(upcoming(data,new Date('2026-12-24T17:00Z'))).toEqual([])
})
