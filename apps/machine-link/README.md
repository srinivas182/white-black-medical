# The small program beside the machines

It stands on a computer in the laboratory, listens to the machines there and sends what they say. It opens no door to the internet: it only calls out, over https.

- It understands how a message is handed over: ASTM records in frames, HL7 version 2 in blocks, and files in a folder. What stands in a message is read on the server.
- A message is written to the disc before the machine hears "I have it". Without internet it waits there and goes out later, in the same order.
- It gets nothing back: no name, no test, no result.
- What it writes on the screen has times and sizes, never a value or a number of a tube.

## Start it

1. Node 22 or newer on the computer. Nothing else has to be installed.
2. On the website: Laboratory, Machines, "How it sends", then "Make the key". Copy the settings, they are shown once.
3. Save them as `settings.json` beside `link.mjs`. Only the person who runs the program may read this file: the key stands in it.
4. `node link.mjs settings.json`

```json
{
  "address": "https://…/api/machines/…",
  "machines": [
    { "name": "Chemistry", "key": "…", "way": "astm", "listen": 4001 },
    { "name": "Counter", "key": "…", "way": "hl7", "connect": { "host": "192.168.1.20", "port": 5000 } },
    { "name": "Urine", "key": "…", "way": "file", "folder": "C:/export/urine" }
  ]
}
```

- `listen`: the machine calls the computer at this number. `host` beside it: only on this address of the computer.
- `connect`: the computer calls the machine.
- `folder`: a file is read when it has stopped growing, and put into `sent`.
- `disc`: where messages wait. Left out: `waiting` beside the settings.

The computer has to start the program by itself after a restart: a service of Linux, or the task planner of Windows. The firewall lets the machines in from the network of the laboratory only.

A machine with an old round plug (serial line) needs a small box that puts it on the network. Which one says the manual of the machine.

## Try it without a machine

`node machines.mjs astm 4001 ABCD234567 GLU 5.4 mmol/L` talks like a made-up machine.

## What we do not know yet

No real machine was ever connected. Manuals differ: before a machine counts, the laboratory compares it side by side with its screen.
