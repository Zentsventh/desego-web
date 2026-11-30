import React, { useEffect, useRef } from "react";

export default function OceanScene({ paused }: { paused: boolean }) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const motionPaused = useRef(paused);
    const invalidate = useRef<() => void>(() => {});
    useEffect(() => {
        motionPaused.current = paused;
        invalidate.current();
    }, [paused]);
    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) {
            return;
        }
        const gl = canvas.getContext("webgl", {
            alpha: true,
            antialias: false,
            powerPreference: "low-power",
        });
        if (!gl) {
            return;
        }
        const canvasElement: HTMLCanvasElement = canvas;
        const glContext: WebGLRenderingContext = gl;
        const vertexSource =
            "attribute vec2 a; void main(){gl_Position=vec4(a,0.,1.);}";
        const fragmentSource = `
            precision mediump float;
            uniform vec2 resolution;
            uniform vec2 pointer;
            uniform float time;
            float wave(vec2 p){
                return sin(p.x*1.8+p.y*2.1+time*.45)
                    +sin(p.x*3.4-p.y*1.5-time*.32)*.45
                    +sin(p.x*5.1+p.y*4.3+time*.22)*.2;
            }
            void main(){
                vec2 uv=gl_FragCoord.xy/resolution;
                float depth=max(.08,.78-uv.y);
                vec2 p=vec2((uv.x-.5)*resolution.x/resolution.y,1.)/depth;
                p+=pointer*.12;
                float surface=wave(p*2.4);
                float shimmer=pow(max(0.,1.-abs(surface)*2.),10.);
                float sunlight=exp(-pow((uv.x-.76)*2.1,2.));
                float alpha=shimmer*sunlight*(1.-smoothstep(.28,.76,uv.y))*.23;
                gl_FragColor=vec4(vec3(.77,.96,1.)*alpha,alpha);
            }`;
        const shaders: WebGLShader[] = [];
        function compile(type: number, source: string): WebGLShader | null {
            const shader = glContext.createShader(type);
            if (!shader) {
                return null;
            }
            glContext.shaderSource(shader, source);
            glContext.compileShader(shader);
            shaders.push(shader);
            return glContext.getShaderParameter(
                shader,
                glContext.COMPILE_STATUS,
            )
                ? shader
                : null;
        }
        const vertex = compile(glContext.VERTEX_SHADER, vertexSource);
        const fragment = compile(glContext.FRAGMENT_SHADER, fragmentSource);
        if (!vertex || !fragment) {
            shaders.forEach((shader) => glContext.deleteShader(shader));
            return;
        }
        const program = glContext.createProgram();
        if (!program) {
            shaders.forEach((shader) => glContext.deleteShader(shader));
            return;
        }
        glContext.attachShader(program, vertex);
        glContext.attachShader(program, fragment);
        glContext.linkProgram(program);
        if (!glContext.getProgramParameter(program, glContext.LINK_STATUS)) {
            glContext.deleteProgram(program);
            shaders.forEach((shader) => glContext.deleteShader(shader));
            return;
        }
        glContext.useProgram(program);
        const buffer = glContext.createBuffer();
        glContext.bindBuffer(glContext.ARRAY_BUFFER, buffer);
        glContext.bufferData(
            glContext.ARRAY_BUFFER,
            new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]),
            glContext.STATIC_DRAW,
        );
        const attribute = glContext.getAttribLocation(program, "a");
        glContext.enableVertexAttribArray(attribute);
        glContext.vertexAttribPointer(
            attribute,
            2,
            glContext.FLOAT,
            false,
            0,
            0,
        );
        const locations = Object.fromEntries(
            ["resolution", "pointer", "time"].map((name) => [
                name,
                glContext.getUniformLocation(program, name),
            ]),
        ) as Record<
            "resolution" | "pointer" | "time",
            WebGLUniformLocation | null
        >;
        const mouse = { x: 0, y: 0 };
        let frame = 0,
            visible = true,
            disposed = false,
            sceneTime = 0,
            previousTime = 0;
        function resize(): void {
            const rect = canvasElement.getBoundingClientRect();
            const scale = Math.min(
                window.devicePixelRatio || 1,
                1.25,
                1100 / Math.max(rect.width, 1),
            );
            canvasElement.width = Math.max(1, Math.round(rect.width * scale));
            canvasElement.height = Math.max(1, Math.round(rect.height * scale));
            glContext.viewport(0, 0, canvasElement.width, canvasElement.height);
            start();
        }
        function move(event: PointerEvent): void {
            const rect = canvasElement.getBoundingClientRect();
            mouse.x = (event.clientX - rect.left) / rect.width - 0.5;
            mouse.y = 0.5 - (event.clientY - rect.top) / rect.height;
        }
        function render(now: number): void {
            frame = 0;
            if (disposed || !visible || document.hidden) {
                return;
            }
            if (!motionPaused.current) {
                sceneTime += Math.min((now - previousTime) * 0.001, 0.05);
            }
            previousTime = now;
            glContext.uniform2f(
                locations.resolution,
                canvasElement.width,
                canvasElement.height,
            );
            glContext.uniform2f(
                locations.pointer,
                motionPaused.current ? 0 : mouse.x,
                motionPaused.current ? 0 : mouse.y,
            );
            glContext.uniform1f(locations.time, sceneTime);
            glContext.drawArrays(glContext.TRIANGLES, 0, 6);
            if (!motionPaused.current) {
                frame = requestAnimationFrame(render);
            }
        }
        function start(): void {
            if (!frame && !disposed && visible && !document.hidden) {
                frame = requestAnimationFrame(render);
            }
        }
        invalidate.current = start;
        const resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(canvas);
        const parentElement = canvasElement.parentElement;
        if (!parentElement) {
            return;
        }
        const observer = new IntersectionObserver((entries) => {
            visible = entries[0].isIntersecting;
            parentElement.dataset.sceneVisible = String(visible);
            if (visible) {
                start();
            } else {
                cancelAnimationFrame(frame);
                frame = 0;
            }
        });
        observer.observe(canvas);
        parentElement.addEventListener("pointermove", move);
        document.addEventListener("visibilitychange", start);
        resize();
        start();
        return () => {
            disposed = true;
            invalidate.current = () => {};
            cancelAnimationFrame(frame);
            resizeObserver.disconnect();
            observer.disconnect();
            parentElement.removeEventListener("pointermove", move);
            document.removeEventListener("visibilitychange", start);
            glContext.deleteBuffer(buffer);
            glContext.deleteProgram(program);
            shaders.forEach((shader) => glContext.deleteShader(shader));
        };
    }, []);
    return <canvas ref={canvasRef} className="im-canvas" aria-hidden="true" />;
}
