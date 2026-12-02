/* Rudolf — Jeremy Henry-Atohengbe — CSC 6370
 * Pure puzzle rules shared by the browser and repeatable Node checks.
 * A chain is a sequence of adjacent slides in one row or column.
 * Each elementary slide counts as one move, including inside a chain.
 */
(function (root) {
    'use strict';
    const SIZES = Object.freeze([3, 4, 6, 8, 10]);

    function validateSize(size) {
        if (!SIZES.includes(size)) throw new Error('Unsupported board size.');
    }

    function solvedBoard(size) {
        validateSize(size);
        return Array.from({ length: size * size }, (_, i) => (i + 1) % (size * size));
    }

    function validateBoard(board, size) {
        validateSize(size);
        if (!Array.isArray(board) || board.length !== size * size ||
            new Set(board).size !== size * size ||
            board.some(value => !Number.isInteger(value) || value < 0 || value >= size * size)) {
            throw new Error('The board must contain each tile and one blank exactly once.');
        }
    }

    function isSolvable(board, size) {
        validateBoard(board, size);
        let inversions = 0;
        for (let i = 0; i < board.length; i++) {
            if (board[i] === 0) continue;
            for (let j = i + 1; j < board.length; j++) {
                if (board[j] !== 0 && board[i] > board[j]) inversions++;
            }
        }
        const blankRowFromBottom = size - Math.floor(board.indexOf(0) / size);
        return size % 2 === 1 ? inversions % 2 === 0 :
            (inversions + blankRowFromBottom) % 2 === 1;
    }

    function createState(size = 4, startingBoard = solvedBoard(size)) {
        if (!isSolvable(startingBoard, size)) throw new Error('The starting board is not solvable.');
        const initial = Object.freeze(startingBoard.slice());
        return Object.freeze({
            size,
            board: Object.freeze(initial.slice()),
            initial,
            moves: 0,
            status: 'ready'
        });
    }

    function isSolved(board) {
        return board.every((value, index) => value === (index + 1) % board.length);
    }

    function legalPath(board, size, index, chain = false) {
        if (!Number.isInteger(index) || index < 0 || index >= board.length) return [];
        const blank = board.indexOf(0);
        if (index === blank) return [];
        const sameRow = Math.floor(index / size) === Math.floor(blank / size);
        const sameColumn = index % size === blank % size;
        if (!sameRow && !sameColumn) return [];
        const distance = sameRow ? Math.abs(index - blank) : Math.abs(index - blank) / size;
        if (!chain && distance !== 1) return [];
        const step = sameRow ? Math.sign(index - blank) : Math.sign(index - blank) * size;
        return Array.from({ length: distance }, (_, i) => blank + step * (i + 1));
    }

    function move(state, index, chain = false) {
        if (state.status === 'completed') return { accepted: false, state, slides: [] };
        const path = legalPath(state.board, state.size, index, chain);
        if (!path.length) return { accepted: false, state, slides: [] };
        const board = state.board.slice();
        let blank = board.indexOf(0);
        const slides = [];
        for (const next of path) {
            slides.push(board[next]);
            [board[blank], board[next]] = [board[next], board[blank]];
            blank = next;
        }
        return {
            accepted: true,
            slides,
            state: Object.freeze({
                ...state,
                board: Object.freeze(board),
                moves: state.moves + slides.length,
                status: isSolved(board) ? 'completed' : 'playing'
            })
        };
    }

    function reset(state) {
        return createState(state.size, state.initial);
    }

    function shuffle(size = 4, steps = size * size * 12) {
        validateSize(size);
        if (!Number.isInteger(steps) || steps < 1 || steps > 100000) {
            throw new Error('Shuffle steps must be between 1 and 100000.');
        }
        const board = solvedBoard(size);
        let previousBlank = -1;
        // Relay shuffle: repeatedly transfer the blank through legal adjacent slides.
        for (let i = 0; i < steps; i++) {
            const blank = board.indexOf(0);
            const options = board.map((_, index) => index).filter(index =>
                index !== previousBlank && legalPath(board, size, index).length === 1);
            const next = options[Math.floor(Math.random() * options.length)];
            [board[blank], board[next]] = [board[next], board[blank]];
            previousBlank = blank;
        }
        if (isSolved(board)) {
            const blank = board.indexOf(0);
            [board[blank], board[blank - 1]] = [board[blank - 1], board[blank]];
        }
        return createState(size, board);
    }

    const api = Object.freeze({ SIZES, solvedBoard, validateBoard, isSolvable,
        createState, isSolved, legalPath, move, reset, shuffle });
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.RudolfPuzzle = api;
})(typeof globalThis !== 'undefined' ? globalThis : this);
